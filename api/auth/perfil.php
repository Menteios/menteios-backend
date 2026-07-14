<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('GET');
manejarOptions();
exigirMetodo('GET');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$usuarioId = $_SESSION['usuario_id'] ?? null;
if ($usuarioId === null) {
    responderError('No hay sesión activa.', 401);
}

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->prepare(
        'SELECT id, usuario, email, nombre, rol, estado, ultimo_acceso
         FROM usuarios
         WHERE id = :id'
    );
    $consulta->execute(['id' => $usuarioId]);
    $usuario = $consulta->fetch();

    if ($usuario === false) {
        session_unset();
        session_destroy();
        responderError('No hay sesión activa.', 401);
    }

    unset($usuario['password_hash']);
    $usuario['id'] = (int) $usuario['id'];

    responderOk($usuario);
} catch (Throwable $error) {
    responderError('No fue posible consultar el perfil.', 500);
}
