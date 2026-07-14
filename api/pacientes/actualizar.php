<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: PUT, OPTIONS');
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

function validarFechaNacimiento(mixed $valor): string
{
    if (!is_string($valor)) {
        responderError(
            'fechaNacimiento debe tener el formato YYYY-MM-DD, ser una fecha válida y no ser posterior a la fecha actual.',
            422
        );
    }

    $fechaNacimiento = trim($valor);
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaNacimiento);
    if (
        $fecha === false
        || $fecha->format('Y-m-d') !== $fechaNacimiento
        || $fecha > new DateTimeImmutable('today')
    ) {
        responderError(
            'fechaNacimiento debe tener el formato YYYY-MM-DD, ser una fecha válida y no ser posterior a la fecha actual.',
            422
        );
    }

    return $fechaNacimiento;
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

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    header('Allow: PUT, OPTIONS');
    responderError('Método HTTP no permitido.', 405);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($id === false) {
    responderError('El id del paciente es obligatorio y debe ser válido.', 400);
}

$datos = leerJson();
$columnas = [
    'nombre' => 'nombre',
    'fechaNacimiento' => 'fecha_nacimiento',
    'telefono' => 'telefono',
    'costoCita' => 'costo_cita',
    'diagnostico' => 'diagnostico',
    'areaTrabajar' => 'area_trabajar',
    'planesEjecucion' => 'plan_ejecucion',
];
$opcionales = ['diagnostico', 'areaTrabajar', 'planesEjecucion'];
$asignaciones = [];
$parametros = ['id' => $id];

foreach ($columnas as $campo => $columna) {
    if (!array_key_exists($campo, $datos)) {
        continue;
    }

    $valor = $datos[$campo];
    if ($campo === 'costoCita') {
        $valor = validarCostoCita($valor);
    } elseif ($campo === 'fechaNacimiento') {
        $valor = validarFechaNacimiento($valor);
    } elseif ($campo === 'telefono') {
        $valor = validarTelefono($valor);
    } elseif (in_array($campo, $opcionales, true)) {
        if ($valor === null) {
            $valor = null;
        } elseif (!is_string($valor)) {
            responderError("El campo {$campo} debe ser texto.", 422);
        } else {
            $valor = trim($valor);
            if ($valor === '') {
                $valor = null;
            } elseif ($campo !== 'planesEjecucion') {
                validarLongitudMaxima($valor, $campo, 500);
            }
        }
    } elseif (!is_string($valor) || trim($valor) === '') {
        responderError("El campo {$campo} debe ser texto y no puede estar vacío.", 422);
    } else {
        $valor = trim($valor);
        validarLongitudMaxima($valor, $campo, 150);
    }

    $asignaciones[] = "{$columna} = :{$campo}";
    $parametros[$campo] = $valor;
}

if ($asignaciones === []) {
    responderError('Debe enviar al menos un campo válido para actualizar.', 422);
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
        'UPDATE pacientes SET ' . implode(', ', $asignaciones) . ' WHERE id = :id'
    );
    $consulta->execute($parametros);

    echo json_encode([
        'ok' => true,
        'datos' => ['id' => $id],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    responderError('No fue posible actualizar el paciente.', 500);
}
