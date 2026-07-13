-- Menteios - estructura de base de datos
-- Compatible con MySQL 5.7+, MySQL 8.0+ y MariaDB 10.4+ (XAMPP).
-- Este archivo no contiene datos de prueba.

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `menteios`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `menteios`;

-- Cuentas de acceso. Las contrasenas deben almacenarse exclusivamente como
-- hashes bcrypt o Argon2 generados y verificados por el futuro backend.
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identificador interno',
  `usuario` VARCHAR(80) NOT NULL COMMENT 'Nombre unico usado para iniciar sesion',
  `email` VARCHAR(254) NULL COMMENT 'Correo unico para recuperar el acceso',
  `password_hash` VARCHAR(255) NOT NULL COMMENT 'Hash bcrypt o Argon2; nunca texto plano',
  `nombre` VARCHAR(150) NULL COMMENT 'Nombre visible del profesional',
  `rol` ENUM('Administrador', 'Psicologo') NOT NULL DEFAULT 'Psicologo' COMMENT 'Permisos de administracion o atencion clinica',
  `estado` ENUM('Activo', 'Inactivo', 'Bloqueado') NOT NULL DEFAULT 'Activo' COMMENT 'Permite deshabilitar la cuenta sin borrarla',
  `ultimo_acceso` DATETIME NULL COMMENT 'Ultimo inicio de sesion exitoso',
  `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de alta',
  `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Ultima modificacion',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuarios_usuario` (`usuario`),
  UNIQUE KEY `uq_usuarios_email` (`email`)
) ENGINE=InnoDB COMMENT='Cuentas y permisos de acceso a Menteios';

-- Tokens temporales para "Olvidaste tu contrasena". Solo se almacena el
-- hash del token. Al borrar una cuenta, sus tokens dejan de tener utilidad y
-- se eliminan; esta cascada no afecta informacion clinica.
CREATE TABLE IF NOT EXISTS `tokens_recuperacion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identificador interno',
  `usuario_id` BIGINT UNSIGNED NOT NULL COMMENT 'Usuario que solicito recuperar el acceso',
  `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 del token; nunca el token original',
  `expira_en` DATETIME NOT NULL COMMENT 'Momento limite de uso',
  `usado_en` DATETIME NULL COMMENT 'Momento de uso; NULL mientras no se haya utilizado',
  `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de solicitud',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tokens_recuperacion_hash` (`token_hash`),
  KEY `idx_tokens_recuperacion_usuario` (`usuario_id`),
  CONSTRAINT `fk_tokens_recuperacion_usuario`
    FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Tokens de un solo uso para recuperar contrasenas';

-- Expediente general. Se almacena la fecha de nacimiento porque es estable;
-- la edad cambia con el tiempo y se calcula en vw_pacientes_frontend.
-- Un paciente con historial debe retirarse mediante estado = 'Inactivo', no
-- mediante borrado fisico.
CREATE TABLE IF NOT EXISTS `pacientes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identificador interno',
  `nombre` VARCHAR(150) NOT NULL COMMENT 'Nombre mostrado y utilizado en busquedas',
  `fecha_nacimiento` DATE NOT NULL COMMENT 'Dato estable desde el cual se calcula la edad',
  `telefono` VARCHAR(20) NOT NULL COMMENT 'Numero de contacto y WhatsApp',
  `diagnostico` VARCHAR(500) NULL COMMENT 'Diagnostico clinico; puede completarse despues del alta',
  `area_trabajar` VARCHAR(500) NULL COMMENT 'Area u objetivo del tratamiento; puede completarse despues del alta',
  `plan_ejecucion` TEXT NULL COMMENT 'Plan clinico; puede completarse despues del alta',
  `estado` ENUM('Activo', 'Inactivo') NOT NULL DEFAULT 'Activo' COMMENT 'Inactivo retira al paciente del uso diario sin borrar su historial',
  `costo_cita` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'Precio sugerido al crear una cita',
  `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de alta',
  `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Ultima modificacion',
  PRIMARY KEY (`id`),
  KEY `idx_pacientes_nombre` (`nombre`),
  KEY `idx_pacientes_estado` (`estado`)
) ENGINE=InnoDB COMMENT='Expediente general de pacientes';

-- Catalogo que evita variantes ortograficas de las terapias conocidas. Las
-- opciones personalizadas se guardan en citas.tipo_terapia_otro.
CREATE TABLE IF NOT EXISTS `tipos_terapia` (
  `id` SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identificador interno',
  `nombre` VARCHAR(100) NOT NULL COMMENT 'Nombre canonico y unico de la terapia',
  `activo` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Indica si aparece al crear nuevas citas',
  `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de alta',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tipos_terapia_nombre` (`nombre`)
) ENGINE=InnoDB COMMENT='Catalogo de terapias disponibles';

-- Programacion de atenciones. No duplica nombre ni telefono del paciente.
-- monto_acordado representa el precio pactado al agendar; no es el importe
-- final cobrado. RESTRICT protege el historial: un paciente con citas no se
-- puede borrar fisicamente y debe cambiarse a estado Inactivo.
CREATE TABLE IF NOT EXISTS `citas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identificador interno',
  `paciente_id` BIGINT UNSIGNED NOT NULL COMMENT 'Paciente propietario de la cita',
  `tipo_terapia_id` SMALLINT UNSIGNED NULL COMMENT 'Terapia seleccionada del catalogo',
  `tipo_terapia_otro` VARCHAR(100) NULL COMMENT 'Nombre libre solo cuando se selecciona Otro',
  `fecha` DATE NOT NULL COMMENT 'Dia programado',
  `hora` TIME NOT NULL COMMENT 'Hora programada',
  `monto_acordado` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'Precio pactado al agendar',
  `estado` ENUM('Programada', 'Cancelada', 'Atendida') NOT NULL DEFAULT 'Programada' COMMENT 'Estado de la programacion',
  `creado_por` BIGINT UNSIGNED NULL COMMENT 'Usuario que registro la cita',
  `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de alta',
  `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Ultima modificacion',
  PRIMARY KEY (`id`),
  KEY `idx_citas_paciente` (`paciente_id`),
  KEY `idx_citas_tipo_terapia` (`tipo_terapia_id`),
  KEY `idx_citas_fecha_hora` (`fecha`, `hora`),
  KEY `idx_citas_estado_fecha` (`estado`, `fecha`),
  CONSTRAINT `fk_citas_paciente`
    FOREIGN KEY (`paciente_id`) REFERENCES `pacientes` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_citas_tipo_terapia`
    FOREIGN KEY (`tipo_terapia_id`) REFERENCES `tipos_terapia` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_citas_usuario`
    FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Citas programadas con pacientes';

-- Resultado clinico de una cita. cita_id es UNIQUE para garantizar como
-- maximo una sesion por cita. Una cita sin fila se interpreta como pendiente;
-- guardar una nota crea un borrador. RESTRICT impide borrar una cita que ya
-- tenga notas o informacion de una sesion.
CREATE TABLE IF NOT EXISTS `sesiones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identificador interno',
  `cita_id` BIGINT UNSIGNED NOT NULL COMMENT 'Cita que origino la sesion',
  `notas_clinicas` TEXT NULL COMMENT 'Observaciones, avances y tareas',
  `duracion_minutos` SMALLINT UNSIGNED NOT NULL DEFAULT 50 COMMENT 'Duracion numerica de la atencion',
  `monto_cobrado` DECIMAL(10,2) UNSIGNED NULL COMMENT 'Importe final; puede diferir del monto acordado',
  `estado` ENUM('Borrador', 'Completada') NOT NULL DEFAULT 'Borrador' COMMENT 'Avance de la nota clinica',
  `completada_en` DATETIME NULL COMMENT 'Momento real en que se completo',
  `actualizado_por` BIGINT UNSIGNED NULL COMMENT 'Ultimo usuario que edito la nota',
  `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de alta',
  `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Ultima modificacion',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sesiones_cita` (`cita_id`),
  KEY `idx_sesiones_estado` (`estado`),
  KEY `idx_sesiones_usuario` (`actualizado_por`),
  CONSTRAINT `fk_sesiones_cita`
    FOREIGN KEY (`cita_id`) REFERENCES `citas` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_sesiones_usuario`
    FOREIGN KEY (`actualizado_por`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Notas y resultado economico de citas atendidas';

-- Metadatos de los machotes mostrados en Reportes. Las rutas apuntan al
-- almacenamiento que defina el backend; no se duplica el contenido de los
-- archivos Word o PDF dentro de la base de datos.
CREATE TABLE IF NOT EXISTS `plantillas_reporte` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identificador interno',
  `nombre_archivo` VARCHAR(255) NOT NULL COMMENT 'Nombre editable mostrado en la interfaz',
  `descripcion` TEXT NOT NULL COMMENT 'Descripcion editable del documento',
  `ruta_word` VARCHAR(500) NULL COMMENT 'Ubicacion del archivo Word',
  `ruta_pdf` VARCHAR(500) NULL COMMENT 'Ubicacion del archivo PDF',
  `activo` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Permite ocultar sin borrar el registro',
  `creado_por` BIGINT UNSIGNED NULL COMMENT 'Usuario que registro la plantilla',
  `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de alta',
  `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Ultima modificacion',
  PRIMARY KEY (`id`),
  KEY `idx_plantillas_nombre` (`nombre_archivo`),
  KEY `idx_plantillas_activo` (`activo`),
  CONSTRAINT `fk_plantillas_usuario`
    FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Machotes clinicos disponibles para exportacion';

-- Vistas de lectura para el futuro backend. Los alias camelCase conservan el
-- contrato actual de React sin acoplarlo al modelo SQL interno.
CREATE OR REPLACE VIEW `vw_pacientes_frontend` AS
SELECT
  p.`id`,
  p.`nombre`,
  TIMESTAMPDIFF(YEAR, p.`fecha_nacimiento`, CURDATE()) AS `edad`,
  p.`diagnostico`,
  p.`area_trabajar` AS `areaTrabajar`,
  p.`plan_ejecucion` AS `planesEjecucion`,
  p.`estado`,
  p.`telefono`,
  p.`costo_cita` AS `costoCita`
FROM `pacientes` p;

CREATE OR REPLACE VIEW `vw_citas_frontend` AS
SELECT
  c.`id`,
  c.`paciente_id` AS `pacienteId`,
  p.`nombre` AS `pacienteNombre`,
  DATE_FORMAT(c.`fecha`, '%Y-%m-%d') AS `fecha`,
  TIME_FORMAT(c.`hora`, '%H:%i') AS `hora`,
  COALESCE(s.`monto_cobrado`, c.`monto_acordado`) AS `monto`,
  COALESCE(tt.`nombre`, c.`tipo_terapia_otro`) AS `tipoTerapia`,
  p.`telefono`,
  CASE WHEN s.`estado` = 'Completada' THEN 'Completada' ELSE 'Pendiente' END AS `estadoSesion`,
  CONCAT(COALESCE(s.`duracion_minutos`, 50), ' min') AS `duracion`,
  COALESCE(s.`notas_clinicas`, '') AS `notasClinicas`
FROM `citas` c
INNER JOIN `pacientes` p ON p.`id` = c.`paciente_id`
LEFT JOIN `tipos_terapia` tt ON tt.`id` = c.`tipo_terapia_id`
LEFT JOIN `sesiones` s ON s.`cita_id` = c.`id`
WHERE c.`estado` <> 'Cancelada';

CREATE OR REPLACE VIEW `vw_reportes_frontend` AS
SELECT
  r.`id`,
  r.`nombre_archivo` AS `nombreArchivo`,
  r.`descripcion`
FROM `plantillas_reporte` r
WHERE r.`activo` = 1;
