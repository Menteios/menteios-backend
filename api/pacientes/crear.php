<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

function responderError(string $mensaje, int $codigo): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'mensaje' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

function leerJson(): array
{
    $contenido = file_get_contents('php://input');
    $datos = json_decode($contenido === false ? '' : $contenido);

    if (!is_object($datos)) {
        responderError('El cuerpo debe contener un objeto JSON válido.', 400);
    }

    return get_object_vars($datos);
}

function textoObligatorio(array $datos, string $campo): string
{
    if (!isset($datos[$campo]) || !is_string($datos[$campo]) || trim($datos[$campo]) === '') {
        responderError("El campo {$campo} es obligatorio.", 422);
    }

    return trim($datos[$campo]);
}

function longitudTexto(string $valor): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($valor, 'UTF-8')
        : strlen($valor);
}

function validarLongitudMaxima(string $valor, string $campo, int $maximo): void
{
    if (longitudTexto($valor) > $maximo) {
        responderError("El campo {$campo} no puede superar {$maximo} caracteres.", 422);
    }
}

function textoOpcional(array $datos, string $campo, ?int $maximo = null): ?string
{
    if (!array_key_exists($campo, $datos) || $datos[$campo] === null) {
        return null;
    }

    if (!is_string($datos[$campo])) {
        responderError("El campo {$campo} debe ser texto.", 422);
    }

    $valor = trim($datos[$campo]);
    if ($valor === '') {
        return null;
    }

    if ($maximo !== null) {
        validarLongitudMaxima($valor, $campo, $maximo);
    }

    return $valor;
}

function validarTelefono(mixed $valor): string
{
    if (!is_string($valor)) {
        responderError('El campo telefono debe ser texto.', 422);
    }

    $telefono = trim($valor);
    $longitud = longitudTexto($telefono);
    if (
        $longitud < 7
        || $longitud > 20
        || preg_match('/^[0-9 +\-]+$/u', $telefono) !== 1
    ) {
        responderError(
            'El campo telefono debe tener entre 7 y 20 caracteres y solo puede contener dígitos, espacios, guiones y el signo +.',
            422
        );
    }

    return $telefono;
}

function validarFechaNacimiento(string $valor): string
{
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    if (
        $fecha === false
        || $fecha->format('Y-m-d') !== $valor
        || $fecha > new DateTimeImmutable('today')
    ) {
        responderError(
            'fechaNacimiento debe tener el formato YYYY-MM-DD, ser una fecha válida y no ser posterior a la fecha actual.',
            422
        );
    }

    return $valor;
}

function validarCostoCita(mixed $valor): float
{
    $esNumerico = is_int($valor)
        || is_float($valor)
        || (is_string($valor) && trim($valor) !== '' && is_numeric(trim($valor)));

    if (!$esNumerico) {
        responderError('costoCita debe ser numérico.', 422);
    }

    $costo = (float) $valor;
    if (
        !is_finite($costo)
        || $costo < 0
        || $costo > 99999999.99
        || abs($costo - round($costo, 2)) > 0.000000001
    ) {
        responderError(
            'costoCita debe ser un número finito entre 0 y 99999999.99, con máximo dos decimales.',
            422
        );
    }

    return $costo;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    responderError('Método HTTP no permitido.', 405);
}

$datos = leerJson();
$nombre = textoObligatorio($datos, 'nombre');
$fechaNacimiento = textoObligatorio($datos, 'fechaNacimiento');
$telefono = validarTelefono($datos['telefono'] ?? null);

validarLongitudMaxima($nombre, 'nombre', 150);
$fechaNacimiento = validarFechaNacimiento($fechaNacimiento);

if (!array_key_exists('costoCita', $datos)) {
    responderError('El campo costoCita es obligatorio.', 422);
}

$costoCita = validarCostoCita($datos['costoCita']);
$diagnostico = textoOpcional($datos, 'diagnostico', 500);
$areaTrabajar = textoOpcional($datos, 'areaTrabajar', 500);
$planesEjecucion = textoOpcional($datos, 'planesEjecucion');

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->prepare(
        'INSERT INTO pacientes
            (nombre, fecha_nacimiento, telefono, costo_cita, diagnostico, area_trabajar, plan_ejecucion)
         VALUES
            (:nombre, :fecha_nacimiento, :telefono, :costo_cita, :diagnostico, :area_trabajar, :plan_ejecucion)'
    );
    $consulta->execute([
        'nombre' => $nombre,
        'fecha_nacimiento' => $fechaNacimiento,
        'telefono' => $telefono,
        'costo_cita' => $costoCita,
        'diagnostico' => $diagnostico,
        'area_trabajar' => $areaTrabajar,
        'plan_ejecucion' => $planesEjecucion,
    ]);

    http_response_code(201);
    echo json_encode([
        'ok' => true,
        'datos' => ['id' => (int) $conexion->lastInsertId()],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    responderError('No fue posible crear el paciente.', 500);
}
