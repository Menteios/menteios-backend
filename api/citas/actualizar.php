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

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    header('Allow: PUT, OPTIONS');
    responderError('Método HTTP no permitido.', 405);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($id === false) {
    responderError('El id de la cita es obligatorio y debe ser un entero positivo.', 400);
}

$datos = leerJson();
$columnas = [
    'pacienteId' => 'paciente_id',
    'fecha' => 'fecha',
    'hora' => 'hora',
    'montoAcordado' => 'monto_acordado',
];
$asignaciones = [];
$parametros = ['id' => $id];

foreach ($columnas as $campo => $columna) {
    if (!array_key_exists($campo, $datos)) {
        continue;
    }

    $valor = match ($campo) {
        'pacienteId' => validarEnteroPositivo($datos[$campo], $campo),
        'fecha' => validarFecha($datos[$campo]),
        'hora' => validarHora($datos[$campo]),
        'montoAcordado' => validarMonto($datos[$campo]),
    };

    $asignaciones[] = "{$columna} = :{$campo}";
    $parametros[$campo] = $valor;
}

// tipoTerapiaId y tipoTerapiaOtro se manejan juntos: si se fija un tipo de
// catálogo se limpia el texto libre (y viceversa), para no dejar ambiguo el
// COALESCE(tt.nombre, tipo_terapia_otro) de vw_citas_frontend.
$tipoTerapiaIdEnviado = array_key_exists('tipoTerapiaId', $datos);
$tipoTerapiaOtroEnviado = array_key_exists('tipoTerapiaOtro', $datos);

if ($tipoTerapiaIdEnviado && $datos['tipoTerapiaId'] !== null) {
    $parametros['tipoTerapiaId'] = validarEnteroPositivo($datos['tipoTerapiaId'], 'tipoTerapiaId');
    $asignaciones[] = 'tipo_terapia_id = :tipoTerapiaId';
    $asignaciones[] = 'tipo_terapia_otro = :tipoTerapiaOtro';
    $parametros['tipoTerapiaOtro'] = null;
} else {
    if ($tipoTerapiaIdEnviado) {
        $asignaciones[] = 'tipo_terapia_id = :tipoTerapiaId';
        $parametros['tipoTerapiaId'] = null;
    }
    if ($tipoTerapiaOtroEnviado) {
        $asignaciones[] = 'tipo_terapia_otro = :tipoTerapiaOtro';
        $parametros['tipoTerapiaOtro'] = validarTipoTerapiaOtro($datos['tipoTerapiaOtro']);
    }
}

if ($asignaciones === []) {
    responderError('Debe enviar al menos un campo válido para actualizar.', 422);
}

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consultaEstado = $conexion->prepare(
        'SELECT estado, tipo_terapia_id, tipo_terapia_otro FROM citas WHERE id = :id'
    );
    $consultaEstado->execute(['id' => $id]);
    $cita = $consultaEstado->fetch();

    if ($cita === false) {
        responderError('Cita no encontrada.', 404);
    }
    if ($cita['estado'] === 'Cancelada') {
        responderError('No es posible actualizar una cita cancelada.', 409);
    }

    if (isset($parametros['pacienteId'])) {
        validarExistencia(
            $conexion,
            'pacientes',
            $parametros['pacienteId'],
            'El paciente indicado no existe.'
        );
    }
    if (isset($parametros['tipoTerapiaId'])) {
        validarExistencia(
            $conexion,
            'tipos_terapia',
            $parametros['tipoTerapiaId'],
            'El tipo de terapia indicado no existe.'
        );
    }

    $tipoTerapiaIdFinal = array_key_exists('tipoTerapiaId', $parametros)
        ? $parametros['tipoTerapiaId']
        : $cita['tipo_terapia_id'];
    $tipoTerapiaOtroFinal = array_key_exists('tipoTerapiaOtro', $parametros)
        ? $parametros['tipoTerapiaOtro']
        : $cita['tipo_terapia_otro'];
    if ($tipoTerapiaIdFinal === null && ($tipoTerapiaOtroFinal === null || trim((string) $tipoTerapiaOtroFinal) === '')) {
        responderError('Debe indicar tipoTerapiaId o tipoTerapiaOtro.', 422);
    }

    $consulta = $conexion->prepare(
        'UPDATE citas SET ' . implode(', ', $asignaciones) . ' WHERE id = :id'
    );
    $consulta->execute($parametros);

    echo json_encode([
        'ok' => true,
        'datos' => ['id' => $id],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    responderError('No fue posible actualizar la cita.', 500);
}
