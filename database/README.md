# Base de datos de Menteios

Esta carpeta define un modelo normalizado para MySQL 5.7+, MySQL 8.0+ y MariaDB 10.4+ incluido en XAMPP. No contiene backend ni modifica el frontend de la aplicación.

## Archivos

- `menteios.sql`: crea la base de datos, tablas, claves, índices, relaciones y vistas. No contiene registros ficticios.
- `datos_prueba.sql`: carga los catálogos y registros ficticios equivalentes a los datos actuales del frontend. No contiene usuarios, contraseñas ni tokens.
- `README.md`: documenta el modelo y el contrato recomendado para el futuro backend.

## Orden de ejecución

Desde phpMyAdmin se deben importar los archivos en este orden:

1. `menteios.sql`
2. `datos_prueba.sql`, únicamente si se requieren registros de demostración

El segundo archivo utiliza `USE menteios;`, por lo que la estructura debe existir antes de ejecutarlo.

El esquema está pensado como instalación inicial. `CREATE TABLE IF NOT EXISTS` no transforma tablas de una versión anterior. Si se importó el antiguo prototipo `menteios_xampp.sql`, primero se debe respaldar la información y preparar una migración revisada; estos archivos no incluyen borrados ni migraciones automáticas de expedientes.

## Tablas y relaciones

| Tabla | Finalidad | Relaciones principales |
|---|---|---|
| `usuarios` | Autenticación, permisos y auditoría. | Es referenciada por citas, sesiones, plantillas y tokens. |
| `tokens_recuperacion` | Recuperación segura de contraseña. | Pertenece a un usuario. |
| `pacientes` | Datos generales y clínicos del paciente. | Tiene muchas citas. |
| `tipos_terapia` | Catálogo normalizado de terapias conocidas. | Es referenciado opcionalmente por citas. |
| `citas` | Programación y monto acordado. | Pertenece a un paciente y puede originar una sesión. |
| `sesiones` | Nota clínica, duración y monto finalmente cobrado. | Pertenece a una única cita. |
| `plantillas_reporte` | Metadatos y rutas de los machotes clínicos. | Puede registrar al usuario creador. |

Durante el alta inicial de un paciente, `diagnostico`, `area_trabajar` y `plan_ejecucion` son opcionales. Estos datos clínicos pueden completarse posteriormente cuando se disponga de la información correspondiente. El nombre, la fecha de nacimiento, el teléfono, el estado y el costo de cita permanecen obligatorios.

`citas.tipo_terapia_id` representa una opción del catálogo. Cuando se utilice la opción “Otro”, el backend debe guardar `tipo_terapia_id` como `NULL` y el texto en `tipo_terapia_otro`.

## Fecha de nacimiento y edad

La tabla `pacientes` guarda `fecha_nacimiento`, no una edad. La fecha de nacimiento es estable, mientras que una edad almacenada quedaría desactualizada cada año.

La vista `vw_pacientes_frontend` calcula el valor esperado por React en el momento de la consulta:

```sql
TIMESTAMPDIFF(YEAR, fecha_nacimiento, CURDATE()) AS edad
```

De esta manera el frontend puede seguir recibiendo `edad` sin que ese valor se almacene de forma redundante.

La compatibilidad automática aplica a las lecturas. Cuando se conecten las altas y ediciones de pacientes, el contrato de escritura deberá recibir una fecha de nacimiento real, por ejemplo `fechaNacimiento`, y convertirla a `fecha_nacimiento`. El backend no debe inventar una fecha de nacimiento a partir de una edad, porque se perderían el día y el mes reales. El frontend actual continúa usando datos locales y no se modifica con este diseño; el ajuste del formulario deberá realizarse como parte de una integración futura aprobada por separado.

## Roles

Solo existen los roles `Administrador` y `Psicologo`:

- `Administrador`: mantenimiento, configuración y administración de accesos.
- `Psicologo`: operación cotidiana y atención clínica.

No existe un rol de asistente porque no corresponde al alcance funcional definido para la aplicación.

## Contraseñas y recuperación

`usuarios.password_hash` debe recibir exclusivamente hashes bcrypt o Argon2 generados por el backend. Nunca debe almacenarse una contraseña en texto plano.

`tokens_recuperacion` almacena únicamente el hash SHA-256 de cada token, su fecha de expiración y su fecha de utilización. El token original solo debe enviarse al usuario y no persistirse. La FK usa `ON DELETE CASCADE` porque un token deja de tener utilidad cuando se elimina su cuenta; esta es la única cascada de borrado y no afecta información clínica.

El archivo de datos de prueba no crea usuarios, contraseñas ni tokens.

## Protección del historial clínico

Las relaciones clínicas utilizan `ON DELETE RESTRICT`:

```text
pacientes 1 ── N citas 1 ── 0..1 sesiones
           RESTRICT       RESTRICT
```

- Un paciente con citas relacionadas no puede eliminarse físicamente.
- Una cita que tenga una sesión o nota clínica tampoco puede eliminarse.
- No se incluyen procedimientos ni consultas para borrar expedientes clínicos.
- Para retirar un paciente del trabajo diario se debe actualizar `pacientes.estado` a `Inactivo`.
- Para conservar una cita sin mostrarla en la agenda puede cambiarse su estado a `Cancelada`.

Las referencias de auditoría hacia `usuarios` utilizan `ON DELETE SET NULL`. Así se puede retirar una cuenta sin eliminar las citas, sesiones o plantillas que registró.

## Montos

`citas.monto_acordado` guarda el precio pactado al agendar. `sesiones.monto_cobrado` guarda el importe final de la atención. No son datos duplicados: pueden diferir por descuentos o ajustes realizados al completar la sesión.

Los ingresos no se almacenan porque son derivables:

```sql
SELECT COALESCE(SUM(monto_cobrado), 0) AS ingresos
FROM sesiones
WHERE estado = 'Completada';
```

Los conectores de MySQL para algunos lenguajes devuelven `DECIMAL` como texto. El backend debe convertir los montos a números antes de responder JSON.

## Vistas para el backend

El backend debe usar estas vistas para las lecturas destinadas al frontend:

- `vw_pacientes_frontend`: devuelve `edad`, `areaTrabajar`, `planesEjecucion` y `costoCita` con los nombres que espera React.
- `vw_citas_frontend`: combina cita, paciente, terapia y sesión; devuelve `pacienteId`, `pacienteNombre`, `tipoTerapia`, `estadoSesion`, `duracion` y `notasClinicas`.
- `vw_reportes_frontend`: devuelve `nombreArchivo` y los metadatos visibles de plantillas activas.

Consultas de lectura recomendadas:

```sql
SELECT * FROM vw_pacientes_frontend ORDER BY nombre;
SELECT * FROM vw_citas_frontend ORDER BY fecha, hora;
SELECT * FROM vw_reportes_frontend ORDER BY nombreArchivo;
```

Las escrituras deben realizarse sobre las tablas base, usando transacciones cuando una operación afecte más de una tabla. Por ejemplo, completar una sesión debe actualizar `sesiones` y cambiar la cita relacionada a `Atendida` dentro de la misma transacción.
