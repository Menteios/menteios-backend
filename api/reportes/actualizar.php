<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('PUT');
manejarOptions();
exigirMetodo('PUT');

$id = obtenerIdDeQuery('id');
$datos = leerJson();

$asignaciones = [];
$parametros = ['id' => $id];

if (array_key_exists('nombreArchivo', $datos)) {
    $nombreArchivo = $datos['nombreArchivo'];
    if (!is_string($nombreArchivo) || trim($nombreArchivo) === '') {
        responderError('El campo nombreArchivo debe ser texto y no puede estar vacío.', 422);
    }
    $nombreArchivo = trim($nombreArchivo);
    $longitud = function_exists('mb_strlen') ? mb_strlen($nombreArchivo, 'UTF-8') : strlen($nombreArchivo);
    if ($longitud > 255) {
        responderError('El campo nombreArchivo no puede superar 255 caracteres.', 422);
    }
    $asignaciones[] = 'nombre_archivo = :nombre_archivo';
    $parametros['nombre_archivo'] = $nombreArchivo;
}

if (array_key_exists('descripcion', $datos)) {
    $descripcion = $datos['descripcion'];
    if (!is_string($descripcion) || trim($descripcion) === '') {
        responderError('El campo descripcion debe ser texto y no puede estar vacío.', 422);
    }
    $asignaciones[] = 'descripcion = :descripcion';
    $parametros['descripcion'] = trim($descripcion);
}

if (array_key_exists('rutaWord', $datos)) {
    $asignaciones[] = 'ruta_word = :ruta_word';
    $parametros['ruta_word'] = textoOpcionalHelper($datos, 'rutaWord', 500);
}

if (array_key_exists('rutaPdf', $datos)) {
    $asignaciones[] = 'ruta_pdf = :ruta_pdf';
    $parametros['ruta_pdf'] = textoOpcionalHelper($datos, 'rutaPdf', 500);
}

if ($asignaciones === []) {
    responderError('Debe enviar al menos un campo válido para actualizar.', 422);
}

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $existe = $conexion->prepare('SELECT id FROM plantillas_reporte WHERE id = :id');
    $existe->execute(['id' => $id]);
    if ($existe->fetch() === false) {
        responderError('Reporte no encontrado.', 404);
    }

    $consulta = $conexion->prepare(
        'UPDATE plantillas_reporte SET ' . implode(', ', $asignaciones) . ' WHERE id = :id'
    );
    $consulta->execute($parametros);

    responderOk(['id' => $id]);
} catch (Throwable $error) {
    responderError('No fue posible actualizar el reporte.', 500);
}
