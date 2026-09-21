<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('POST');
manejarOptions();
exigirMetodo('POST');

$datos = leerJson();

$usuarioTexto = array_key_exists('usuario', $datos) ? $datos['usuario'] : null;
$password = array_key_exists('password', $datos) ? $datos['password'] : null;

if (!is_string($usuarioTexto) || trim($usuarioTexto) === '') {
    responderError('El campo usuario es obligatorio.', 422);
}
if (!is_string($password) || $password === '') {
    responderError('El campo password es obligatorio.', 422);
}
$usuarioTexto = trim($usuarioTexto);

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->prepare(
        'SELECT id, usuario, password_hash, nombre, rol, estado
         FROM usuarios
         WHERE usuario = :usuario1 OR email = :usuario2'
    );
    $consulta->execute(['usuario1' => $usuarioTexto, 'usuario2' => $usuarioTexto]);
    $usuario = $consulta->fetch();

    if ($usuario === false || !password_verify($password, $usuario['password_hash'])) {
        responderError('Usuario o contraseña incorrectos.', 401);
    }
    if ($usuario['estado'] !== 'Activo') {
        responderError('La cuenta está inactiva o bloqueada.', 403);
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    session_regenerate_id(true);
    $_SESSION['usuario_id'] = (int) $usuario['id'];

    $actualizarAcceso = $conexion->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = :id');
    $actualizarAcceso->execute(['id' => $usuario['id']]);

    responderOk([
        'id' => (int) $usuario['id'],
        'usuario' => $usuario['usuario'],
        'nombre' => $usuario['nombre'],
        'rol' => $usuario['rol'],
    ]);
} catch (Throwable $error) {
    responderError('No fue posible iniciar sesión.', 500);
}
