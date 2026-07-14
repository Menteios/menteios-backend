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
        'SELECT id, nombre FROM tipos_terapia WHERE activo = 1 ORDER BY nombre'
    );
    $tipos = $consulta->fetchAll();

    responderOk($tipos);
} catch (Throwable $error) {
    responderError('No fue posible consultar los tipos de terapia.', 500);
}
