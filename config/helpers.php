<?php

declare(strict_types=1);

/**
 * Helpers compartidos SOLO por los módulos nuevos (sesiones, tipos-terapia,
 * reportes, auth). Los módulos de pacientes y citas ya probados no usan este
 * archivo para no arriesgar su comportamiento.
 */

function enviarCors(string $metodos): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: http://localhost:5173');
    header('Access-Control-Allow-Credentials: true');
    header("Access-Control-Allow-Methods: {$metodos}, OPTIONS");
    header('Access-Control-Allow-Headers: Content-Type');
}

function responderError(string $mensaje, int $codigo): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'mensaje' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

function responderOk(mixed $datos, int $codigo = 200): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => true, 'datos' => $datos], JSON_UNESCAPED_UNICODE);
    exit;
}

function manejarOptions(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function exigirMetodo(string $metodo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $metodo) {
        header("Allow: {$metodo}, OPTIONS");
        responderError('Método HTTP no permitido.', 405);
    }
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

/**
 * Como leerJson(), pero un cuerpo vacío se trata como "sin cambios" (array
 * vacío) en vez de error. Para endpoints donde el body es opcional, como
 * completar una sesión sin modificar sus campos.
 */
function leerJsonOpcional(): array
{
    $contenido = file_get_contents('php://input');
    if ($contenido === false || trim($contenido) === '') {
        return [];
    }

    $datos = json_decode($contenido);
    if (!is_object($datos)) {
        responderError('El cuerpo debe contener un objeto JSON válido.', 400);
    }

    return get_object_vars($datos);
}

function obtenerIdDeQuery(string $nombre = 'id'): int
{
    $id = filter_var($_GET[$nombre] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($id === false) {
        responderError("El {$nombre} es obligatorio y debe ser un entero positivo.", 400);
    }

    return $id;
}

function validarEnteroPositivo(mixed $valor, string $campo, int $maximo = PHP_INT_MAX): int
{
    if (!is_int($valor) && !is_string($valor)) {
        responderError("El campo {$campo} debe ser un entero positivo.", 422);
    }

    $entero = filter_var($valor, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => $maximo],
    ]);
    if ($entero === false) {
        responderError("El campo {$campo} debe ser un entero positivo.", 422);
    }

    return $entero;
}

function validarFecha(mixed $valor, string $campo = 'fecha'): string
{
    if (!is_string($valor)) {
        responderError("El campo {$campo} debe tener el formato YYYY-MM-DD y ser una fecha válida.", 422);
    }

    $texto = trim($valor);
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
    if ($fecha === false || $fecha->format('Y-m-d') !== $texto) {
        responderError("El campo {$campo} debe tener el formato YYYY-MM-DD y ser una fecha válida.", 422);
    }

    return $texto;
}

function validarHora(mixed $valor, string $campo = 'hora'): string
{
    if (!is_string($valor)) {
        responderError("El campo {$campo} debe tener el formato HH:MM.", 422);
    }

    $texto = trim($valor);
    $hora = DateTimeImmutable::createFromFormat('!H:i', $texto);
    if ($hora === false || $hora->format('H:i') !== $texto) {
        responderError("El campo {$campo} debe tener el formato HH:MM.", 422);
    }

    return $texto;
}

function validarMontoDecimal(mixed $valor, string $campo, float $min = 0, float $max = 99999999.99): float
{
    $esNumerico = is_int($valor)
        || is_float($valor)
        || (is_string($valor) && trim($valor) !== '' && is_numeric(trim($valor)));

    if (!$esNumerico) {
        responderError("El campo {$campo} debe ser numérico.", 422);
    }

    $monto = (float) $valor;
    if (
        !is_finite($monto)
        || $monto < $min
        || $monto > $max
        || abs($monto - round($monto, 2)) > 0.000000001
    ) {
        responderError(
            "El campo {$campo} debe ser un número finito entre {$min} y {$max}, con máximo dos decimales.",
            422
        );
    }

    return $monto;
}

function textoOpcionalHelper(array $datos, string $campo, ?int $maximo = null): ?string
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
        $longitud = function_exists('mb_strlen') ? mb_strlen($valor, 'UTF-8') : strlen($valor);
        if ($longitud > $maximo) {
            responderError("El campo {$campo} no puede superar {$maximo} caracteres.", 422);
        }
    }

    return $valor;
}

function validarExistencia(PDO $conexion, string $tabla, int $id, string $mensaje): void
{
    $consulta = $conexion->prepare("SELECT id FROM {$tabla} WHERE id = :id");
    $consulta->execute(['id' => $id]);
    if ($consulta->fetch() === false) {
        responderError($mensaje, 422);
    }
}
