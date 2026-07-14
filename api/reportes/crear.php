<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('POST');
manejarOptions();
exigirMetodo('POST');

$datos = leerJson();

$nombreArchivo = array_key_exists('nombreArchivo', $datos) ? $datos['nombreArchivo'] : null;
if (!is_string($nombreArchivo) || trim($nombreArchivo) === '') {
    responderError('El campo nombreArchivo es obligatorio.', 422);
}
$nombreArchivo = trim($nombreArchivo);
$longitudNombre = function_exists('mb_strlen') ? mb_strlen($nombreArchivo, 'UTF-8') : strlen($nombreArchivo);
if ($longitudNombre > 255) {
    responderError('El campo nombreArchivo no puede superar 255 caracteres.', 422);
}

$descripcion = array_key_exists('descripcion', $datos) ? $datos['descripcion'] : null;
if (!is_string($descripcion) || trim($descripcion) === '') {
    responderError('El campo descripcion es obligatorio.', 422);
}
$descripcion = trim($descripcion);

$rutaWord = textoOpcionalHelper($datos, 'rutaWord', 500);
$rutaPdf = textoOpcionalHelper($datos, 'rutaPdf', 500);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$creadoPor = $_SESSION['usuario_id'] ?? null;

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->prepare(
        'INSERT INTO plantillas_reporte
            (nombre_archivo, descripcion, ruta_word, ruta_pdf, activo, creado_por)
         VALUES
            (:nombre_archivo, :descripcion, :ruta_word, :ruta_pdf, 1, :creado_por)'
    );
    $consulta->execute([
        'nombre_archivo' => $nombreArchivo,
        'descripcion' => $descripcion,
        'ruta_word' => $rutaWord,
        'ruta_pdf' => $rutaPdf,
        'creado_por' => $creadoPor,
    ]);

    responderOk(['id' => (int) $conexion->lastInsertId()], 201);
} catch (Throwable $error) {
    responderError('No fue posible crear el reporte.', 500);
}
