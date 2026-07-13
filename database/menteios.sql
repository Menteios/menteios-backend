-- =========================================================
-- BASE DE DATOS: MENTEIOS
-- Sistema de gestión para consultorio de psicología
-- =========================================================

CREATE DATABASE IF NOT EXISTS menteios
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE menteios;

-- =========================================================
-- TABLA: pacientes
-- Almacena la información principal de cada paciente.
-- =========================================================

CREATE TABLE IF NOT EXISTS pacientes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    fecha_nacimiento DATE NULL,
    diagnostico VARCHAR(255) NULL,
    area_trabajar VARCHAR(255) NULL,
    plan_ejecucion TEXT NULL,
    estado ENUM('Activo', 'Inactivo') NOT NULL DEFAULT 'Activo',
    telefono VARCHAR(20) NULL,
    costo_cita DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
);

-- =========================================================
-- TABLA: citas
-- Almacena las citas y la información básica de cada sesión.
-- =========================================================

CREATE TABLE IF NOT EXISTS citas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    paciente_id INT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    monto DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tipo_terapia VARCHAR(100) NOT NULL,
    estado_sesion ENUM('Pendiente', 'Completada', 'Cancelada')
        NOT NULL DEFAULT 'Pendiente',
    duracion_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 50,
    notas_clinicas TEXT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_citas_pacientes
        FOREIGN KEY (paciente_id)
        REFERENCES pacientes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);