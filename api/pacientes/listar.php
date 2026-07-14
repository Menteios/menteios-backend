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
    $consulta = $conexion->query(
        'SELECT * FROM vw_pacientes_frontend ORDER BY nombre'
    );
    $pacientes = $consulta->fetchAll();

    foreach ($pacientes as &$paciente) {
        $paciente['costoCita'] = (float) $paciente['costoCita'];
    }
    unset($paciente);

    echo json_encode([
        'ok' => true,
        'datos' => $pacientes,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'mensaje' => 'No fue posible consultar los pacientes.',
    ], JSON_UNESCAPED_UNICODE);
}
