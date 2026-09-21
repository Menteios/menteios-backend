<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('GET');
manejarOptions();
exigirMetodo('GET');

$id = obtenerIdDeQuery('id');

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->prepare(
        'SELECT
            id,
            nombre_archivo AS nombreArchivo,
            descripcion,
            ruta_word AS rutaWord,
            ruta_pdf AS rutaPdf,
            activo
         FROM plantillas_reporte
         WHERE id = :id'
    );
    $consulta->execute(['id' => $id]);
    $reporte = $consulta->fetch();

    if ($reporte === false) {
        responderError('Reporte no encontrado.', 404);
    }

    $reporte['activo'] = (bool) $reporte['activo'];

    responderOk($reporte);
} catch (Throwable $error) {
    responderError('No fue posible consultar el reporte.', 500);
}
