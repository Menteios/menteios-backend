<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';

try {
    $conexion = obtenerConexion();

    echo json_encode([
        'ok' => true,
        'mensaje' => 'Conexión con MySQL realizada correctamente.',
        'baseDatos' => 'menteios',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    http_response_code(500);

    echo json_encode([
        'ok' => false,
        'mensaje' => $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}