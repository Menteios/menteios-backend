<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

function responderError(string $mensaje, int $codigo): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'mensaje' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    responderError('Método HTTP no permitido.', 405);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($id === false) {
    responderError('El id de la cita es obligatorio y debe ser un entero positivo.', 400);
}

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->prepare(
        'SELECT * FROM vw_citas_frontend WHERE id = :id'
    );
    $consulta->execute(['id' => $id]);
    $cita = $consulta->fetch();

    if ($cita === false) {
        responderError('Cita no encontrada.', 404);
    }

    $cita['monto'] = (float) $cita['monto'];

    echo json_encode([
        'ok' => true,
        'datos' => $cita,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    responderError('No fue posible consultar la cita.', 500);
}
