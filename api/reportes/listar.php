<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('GET');
manejarOptions();
exigirMetodo('GET');

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->query(
        'SELECT
            id,
            nombre_archivo AS nombreArchivo,
            descripcion,
            ruta_word AS rutaWord,
            ruta_pdf AS rutaPdf,
            activo
         FROM plantillas_reporte
         ORDER BY nombre_archivo'
    );
    $reportes = $consulta->fetchAll();

    foreach ($reportes as &$reporte) {
        $reporte['activo'] = (bool) $reporte['activo'];
    }
    unset($reporte);

    responderOk($reportes);
} catch (Throwable $error) {
    responderError('No fue posible consultar los reportes.', 500);
}
