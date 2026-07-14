<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'mensaje' => 'Método HTTP no permitido.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->prepare(
        'SELECT * FROM vw_citas_frontend ORDER BY fecha, hora'
    );
    $consulta->execute();
    $citas = $consulta->fetchAll();

    foreach ($citas as &$cita) {
        $cita['monto'] = (float) $cita['monto'];
    }
    unset($cita);

    echo json_encode([
        'ok' => true,
        'datos' => $citas,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'mensaje' => 'No fue posible consultar las citas.',
    ], JSON_UNESCAPED_UNICODE);
}
