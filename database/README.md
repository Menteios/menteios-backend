# Base de datos de Menteios

Esta carpeta contiene el diseño inicial de la base de datos para la aplicación Menteios.

## Archivos

- `menteios.sql`: crea la base de datos y sus tablas.
- `datos_prueba.sql`: inserta registros de prueba.

## Orden de ejecución

1. Ejecutar `menteios.sql`.
2. Ejecutar `datos_prueba.sql`.

## Tablas principales

### usuarios

Almacena las cuentas autorizadas para acceder al sistema.

### pacientes

Almacena la información general y clínica de los pacientes.

### citas

Almacena las citas y los datos relacionados con la sesión, como fecha, hora, tipo de terapia, monto, duración, estado y notas clínicas.

## Relaciones

Cada cita pertenece a un paciente mediante la columna:

```sql
paciente_id