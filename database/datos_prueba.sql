USE `menteios`;

START TRANSACTION;

-- Usuario de prueba para probar api/auth/login.php.
-- usuario: admin  |  password: Admin1234  (hash generado con password_hash(), BCRYPT)
INSERT IGNORE INTO `usuarios` (`id`, `usuario`, `email`, `password_hash`, `nombre`, `rol`, `estado`) VALUES
  (1, 'admin', 'admin@menteios.test', '$2y$10$Yq/KiTTZw05MkYqkDD4D7.olnDZHVPnAlVDq7teKyYWu75Rurr8Z6', 'Administrador Menteios', 'Administrador', 'Activo');

INSERT IGNORE INTO `tipos_terapia` (`id`, `nombre`) VALUES
  (1, 'Cognitivo-conductual'),
  (2, 'Terapia breve'),
  (3, 'Psicoanálisis'),
  (4, 'Gestalt');

INSERT IGNORE INTO `pacientes`
  (`id`, `nombre`, `fecha_nacimiento`, `telefono`, `diagnostico`, `area_trabajar`, `plan_ejecucion`, `estado`, `costo_cita`)
VALUES
  (1, 'María García', '1991-09-14', '9991539004', 'Trastorno de ansiedad generalizada', 'Manejo del estrés y regulación emocional', '12 sesiones - Técnicas cognitivo-conductuales', 'Activo', 800.00),
  (2, 'Carlos López', '1997-11-02', '9991539004', 'Depresión leve', 'Autoestima y habilidades sociales', '8 sesiones - Activación conductual', 'Activo', 650.00),
  (3, 'Ana Martínez', '1985-03-21', '9991539004', 'Fobia específica', 'Exposición gradual y desensibilización', '10 sesiones - Terapia de exposición', 'Activo', 800.00),
  (4, 'Pedro Sánchez', '1988-12-05', '9991539004', 'Trastorno de estrés postraumático', 'Regulación emocional y manejo del estrés', '15 sesiones - EMDR', 'Activo', 700.00);

INSERT IGNORE INTO `citas`
  (`id`, `paciente_id`, `tipo_terapia_id`, `fecha`, `hora`, `monto_acordado`, `estado`)
VALUES
  (1, 1, 1, '2026-06-09', '10:00:00', 800.00, 'Atendida'),
  (2, 2, 2, '2026-06-09', '12:00:00', 650.00, 'Atendida'),
  (3, 3, 3, '2026-06-10', '09:30:00', 800.00, 'Programada'),
  (4, 4, 4, '2026-06-10', '11:00:00', 700.00, 'Programada'),
  (5, 1, 1, '2026-06-13', '09:00:00', 800.00, 'Programada'),
  (6, 3, 3, '2026-06-13', '11:30:00', 800.00, 'Programada'),
  (7, 2, 2, '2026-06-15', '10:00:00', 650.00, 'Programada'),
  (8, 4, 4, '2026-06-17', '15:00:00', 700.00, 'Programada');

INSERT IGNORE INTO `sesiones`
  (`id`, `cita_id`, `notas_clinicas`, `duracion_minutos`, `monto_cobrado`, `estado`, `completada_en`)
VALUES
  (1, 1, 'Avance en técnicas de respiración. Tarea: diario de pensamientos.', 50, 800.00, 'Completada', '2026-06-09 10:50:00'),
  (2, 2, 'Identificación de patrones de evitación social.', 50, 650.00, 'Completada', '2026-06-09 12:50:00'),
  (3, 3, 'Exploración de conflictos inconscientes y su impacto emocional.', 50, 800.00, 'Borrador', NULL),
  (4, 4, 'Procesamiento de recuerdos traumáticos. Fase de estabilización.', 50, 700.00, 'Borrador', NULL);

INSERT IGNORE INTO `plantillas_reporte` (`id`, `nombre_archivo`, `descripcion`) VALUES
  (1, 'Hoja de seguimiento', 'Contiene el objetivo de la sesión, lo verbalizado por el paciente en sesión, conducta observada, atención, información referida por la familia y recomendaciones.'),
  (2, 'Formato solicitud llenado de cuestionarios', 'La psicóloga solicita a los docentes que completen las Escalas de Evaluación del alumno con base en sus observaciones en el aula, para apoyar su proceso de evaluación y diagnóstico clínico.'),
  (3, 'Solicitud de permiso para realizar observación áulica', 'Solicitud de autorización para observar al alumno en el aula como apoyo a su proceso de evaluación y diagnóstico clínico.'),
  (4, 'Registro de sesión con equipo escolar, familiar y especialista externa', 'Contiene los acuerdos y compromisos.');

COMMIT;
