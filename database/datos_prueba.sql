-- =========================================================
-- DATOS DE PRUEBA PARA MENTEIOS
-- Ejecutar después de database/menteios.sql
-- =========================================================

USE menteios;

INSERT INTO usuarios (
    nombre,
    correo,
    contrasena_hash,
    rol,
    estado
) VALUES (
    'Administrador Menteios',
    'admin@menteios.local',
    '$2y$10$REEMPLAZAR_POR_HASH_REAL',
    'Administrador',
    'Activo'
);

INSERT INTO pacientes (
    nombre,
    fecha_nacimiento,
    diagnostico,
    area_trabajar,
    plan_ejecucion,
    estado,
    telefono,
    costo_cita
) VALUES
(
    'María García',
    '1992-04-15',
    'Trastorno de ansiedad generalizada',
    'Manejo del estrés y regulación emocional',
    '12 sesiones - Técnicas cognitivo-conductuales',
    'Activo',
    '9991539004',
    800.00
),
(
    'Carlos López',
    '1998-08-22',
    'Depresión leve',
    'Autoestima y habilidades sociales',
    '8 sesiones - Activación conductual',
    'Activo',
    '9991539004',
    650.00
),
(
    'Ana Martínez',
    '1985-01-10',
    'Fobia específica',
    'Exposición gradual y desensibilización',
    '10 sesiones - Terapia de exposición',
    'Activo',
    '9991539004',
    800.00
),
(
    'Pedro Sánchez',
    '1989-11-03',
    'Trastorno de estrés postraumático',
    'Regulación emocional y manejo del estrés',
    '15 sesiones - EMDR',
    'Activo',
    '9991539004',
    700.00
);

INSERT INTO citas (
    paciente_id,
    fecha,
    hora,
    monto,
    tipo_terapia,
    estado_sesion,
    duracion_minutos,
    notas_clinicas
) VALUES
(
    1,
    '2026-06-09',
    '10:00:00',
    800.00,
    'Cognitivo-conductual',
    'Completada',
    50,
    'Avance en técnicas de respiración. Tarea: diario de pensamientos.'
),
(
    2,
    '2026-06-09',
    '12:00:00',
    650.00,
    'Terapia breve',
    'Completada',
    50,
    'Identificación de patrones de evitación social.'
),
(
    3,
    '2026-06-10',
    '09:30:00',
    800.00,
    'Psicoanálisis',
    'Pendiente',
    50,
    'Exploración de conflictos inconscientes y su impacto emocional.'
),
(
    4,
    '2026-06-10',
    '11:00:00',
    700.00,
    'Gestalt',
    'Pendiente',
    50,
    'Procesamiento de recuerdos traumáticos. Fase de estabilización.'
);