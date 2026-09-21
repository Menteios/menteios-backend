<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('DELETE');
manejarOptions();
exigirMetodo('DELETE');

$id = obtenerIdDeQuery('id');

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();

    $consulta = $conexion->prepare('SELECT estado FROM sesiones WHERE id = :id');
    $consulta->execute(['id' => $id]);
    $sesion = $consulta->fetch();

    if ($sesion === false) {
        responderError('Sesión no encontrada.', 404);
    }
    if ($sesion['estado'] === 'Completada') {
        responderError('No se puede eliminar una sesión completada.', 409);
    }

    $eliminar = $conexion->prepare('DELETE FROM sesiones WHERE id = :id');
    $eliminar->execute(['id' => $id]);

    responderOk(['id' => $id]);
} catch (Throwable $error) {
    responderError('No fue posible eliminar la sesión.', 500);
}
