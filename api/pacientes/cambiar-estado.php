<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: PATCH, OPTIONS');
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

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    header('Allow: PATCH, OPTIONS');
    responderError('Método HTTP no permitido.', 405);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($id === false) {
    responderError('El id del paciente es obligatorio y debe ser válido.', 400);
}

$contenido = file_get_contents('php://input');
$datosJson = json_decode($contenido === false ? '' : $contenido);
if (!is_object($datosJson)) {
    responderError('El cuerpo debe contener un objeto JSON válido.', 400);
}
$datos = get_object_vars($datosJson);

$estado = $datos['estado'] ?? null;
if (!is_string($estado) || !in_array($estado, ['Activo', 'Inactivo'], true)) {
    responderError('El estado solo puede ser Activo o Inactivo.', 422);
}

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $existe = $conexion->prepare('SELECT id FROM pacientes WHERE id = :id');
    $existe->execute(['id' => $id]);
    if ($existe->fetch() === false) {
        responderError('Paciente no encontrado.', 404);
    }

    $consulta = $conexion->prepare(
        'UPDATE pacientes SET estado = :estado WHERE id = :id'
    );
    $consulta->execute(['estado' => $estado, 'id' => $id]);

    echo json_encode([
        'ok' => true,
        'datos' => ['id' => $id, 'estado' => $estado],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    responderError('No fue posible cambiar el estado del paciente.', 500);
}
