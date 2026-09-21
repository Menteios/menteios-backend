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

function validarEnteroPositivo(mixed $valor, string $campo): int
{
    if (!is_int($valor) && !is_string($valor)) {
        responderError("El campo {$campo} debe ser un entero positivo.", 422);
    }

    $entero = filter_var($valor, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($entero === false) {
        responderError("El campo {$campo} debe ser un entero positivo.", 422);
    }

    return $entero;
}

function validarFecha(mixed $valor): string
{
    if (!is_string($valor)) {
        responderError('El campo fecha debe tener el formato YYYY-MM-DD y ser una fecha válida.', 422);
    }

    $fechaTexto = trim($valor);
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaTexto);
    if ($fecha === false || $fecha->format('Y-m-d') !== $fechaTexto) {
        responderError('El campo fecha debe tener el formato YYYY-MM-DD y ser una fecha válida.', 422);
    }

    return $fechaTexto;
}

function validarHora(mixed $valor): string
{
    if (!is_string($valor)) {
        responderError('El campo hora debe tener el formato HH:MM.', 422);
    }

    $horaTexto = trim($valor);
    $hora = DateTimeImmutable::createFromFormat('!H:i', $horaTexto);
    if ($hora === false || $hora->format('H:i') !== $horaTexto) {
        responderError('El campo hora debe tener el formato HH:MM.', 422);
    }

    return $horaTexto;
}

function validarMonto(mixed $valor): float
{
    $esNumerico = is_int($valor)
        || is_float($valor)
        || (is_string($valor) && trim($valor) !== '' && is_numeric(trim($valor)));

    if (!$esNumerico) {
        responderError('El campo montoAcordado debe ser numérico.', 422);
    }

    $monto = (float) $valor;
    if (
        !is_finite($monto)
        || $monto < 0
        || $monto > 99999999.99
        || abs($monto - round($monto, 2)) > 0.000000001
    ) {
        responderError(
            'El campo montoAcordado debe ser un número finito entre 0 y 99999999.99, con máximo dos decimales.',
            422
        );
    }

    return $monto;
}

function validarTipoTerapiaOtro(mixed $valor): ?string
{
    if ($valor === null) {
        return null;
    }
    if (!is_string($valor)) {
        responderError('El campo tipoTerapiaOtro debe ser texto.', 422);
    }

    $texto = trim($valor);
    if ($texto === '') {
        return null;
    }
    $longitud = function_exists('mb_strlen')
        ? mb_strlen($texto, 'UTF-8')
        : strlen($texto);
    if ($longitud > 100) {
        responderError('El campo tipoTerapiaOtro no puede superar 100 caracteres.', 422);
    }

    return $texto;
}

function validarExistencia(PDO $conexion, string $tabla, int $id, string $mensaje): void
{
    $consulta = $conexion->prepare("SELECT id FROM {$tabla} WHERE id = :id");
    $consulta->execute(['id' => $id]);
    if ($consulta->fetch() === false) {
        responderError($mensaje, 422);
    }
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
$obligatorios = ['pacienteId', 'fecha', 'hora', 'montoAcordado'];
foreach ($obligatorios as $campo) {
    if (!array_key_exists($campo, $datos)) {
        responderError("El campo {$campo} es obligatorio.", 422);
    }
}

$pacienteId = validarEnteroPositivo($datos['pacienteId'], 'pacienteId');
$fecha = validarFecha($datos['fecha']);
$hora = validarHora($datos['hora']);
$montoAcordado = validarMonto($datos['montoAcordado']);
$tipoTerapiaOtro = validarTipoTerapiaOtro($datos['tipoTerapiaOtro'] ?? null);

$tipoTerapiaId = null;
if (array_key_exists('tipoTerapiaId', $datos) && $datos['tipoTerapiaId'] !== null) {
    $tipoTerapiaId = validarEnteroPositivo($datos['tipoTerapiaId'], 'tipoTerapiaId');
    $tipoTerapiaOtro = null;
} elseif ($tipoTerapiaOtro === null) {
    responderError('Debe indicar tipoTerapiaId o tipoTerapiaOtro.', 422);
}

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    validarExistencia($conexion, 'pacientes', $pacienteId, 'El paciente indicado no existe.');
    if ($tipoTerapiaId !== null) {
        validarExistencia($conexion, 'tipos_terapia', $tipoTerapiaId, 'El tipo de terapia indicado no existe.');
    }

    $consulta = $conexion->prepare(
        'INSERT INTO citas
            (paciente_id, tipo_terapia_id, tipo_terapia_otro, fecha, hora, monto_acordado, estado)
         VALUES
            (:paciente_id, :tipo_terapia_id, :tipo_terapia_otro, :fecha, :hora, :monto_acordado, :estado)'
    );
    $consulta->execute([
        'paciente_id' => $pacienteId,
        'tipo_terapia_id' => $tipoTerapiaId,
        'tipo_terapia_otro' => $tipoTerapiaOtro,
        'fecha' => $fecha,
        'hora' => $hora,
        'monto_acordado' => $montoAcordado,
        'estado' => 'Programada',
    ]);

    http_response_code(201);
    echo json_encode([
        'ok' => true,
        'datos' => ['id' => (int) $conexion->lastInsertId()],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    responderError('No fue posible crear la cita.', 500);
}
