<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('PATCH');
manejarOptions();
exigirMetodo('PATCH');

$id = obtenerIdDeQuery('id');
$datos = leerJson();

if (!array_key_exists('activo', $datos) || !is_bool($datos['activo'])) {
    responderError('El campo activo es obligatorio y debe ser booleano.', 422);
}
$activo = $datos['activo'];

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $existe = $conexion->prepare('SELECT id FROM plantillas_reporte WHERE id = :id');
    $existe->execute(['id' => $id]);
    if ($existe->fetch() === false) {
        responderError('Reporte no encontrado.', 404);
    }

    $consulta = $conexion->prepare(
        'UPDATE plantillas_reporte SET activo = :activo WHERE id = :id'
    );
    $consulta->execute(['activo' => $activo ? 1 : 0, 'id' => $id]);

    responderOk(['id' => $id, 'activo' => $activo]);
} catch (Throwable $error) {
    responderError('No fue posible cambiar el estado del reporte.', 500);
}
