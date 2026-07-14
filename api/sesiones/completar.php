<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('PATCH');
manejarOptions();
exigirMetodo('PATCH');

$id = obtenerIdDeQuery('id');
$datos = leerJsonOpcional();

require_once __DIR__ . '/../../config/database.php';

$conexion = null;

try {
    $conexion = obtenerConexion();

    $consultaSesion = $conexion->prepare(
        'SELECT s.id, s.cita_id, s.notas_clinicas, s.duracion_minutos, s.monto_cobrado, s.estado, c.estado AS estado_cita
         FROM sesiones s
         INNER JOIN citas c ON c.id = s.cita_id
         WHERE s.id = :id'
    );
    $consultaSesion->execute(['id' => $id]);
    $sesion = $consultaSesion->fetch();

    if ($sesion === false) {
        responderError('Sesión no encontrada.', 404);
    }
    if ($sesion['estado'] === 'Completada') {
        responderError('La sesión ya está completada.', 409);
    }
    if ($sesion['estado_cita'] === 'Cancelada') {
        responderError('No se puede completar una sesión de una cita cancelada.', 409);
    }

    $notasClinicas = array_key_exists('notasClinicas', $datos)
        ? textoOpcionalHelper($datos, 'notasClinicas')
        : $sesion['notas_clinicas'];

    if (array_key_exists('duracionMinutos', $datos) && $datos['duracionMinutos'] !== null) {
        $duracionMinutos = validarEnteroPositivo($datos['duracionMinutos'], 'duracionMinutos', 600);
    } else {
        $duracionMinutos = (int) $sesion['duracion_minutos'];
    }

    if (array_key_exists('montoCobrado', $datos) && $datos['montoCobrado'] !== null) {
        $montoCobrado = validarMontoDecimal($datos['montoCobrado'], 'montoCobrado');
    } else {
        $montoCobrado = $sesion['monto_cobrado'] !== null ? (float) $sesion['monto_cobrado'] : null;
    }

    if ($notasClinicas === null || trim($notasClinicas) === '') {
        responderError('Las notas clínicas son obligatorias para completar la sesión.', 422);
    }
    if ($montoCobrado === null) {
        responderError('El monto cobrado es obligatorio para completar la sesión.', 422);
    }

    $conexion->beginTransaction();

    $actualizarSesion = $conexion->prepare(
        'UPDATE sesiones
         SET notas_clinicas = :notas_clinicas,
             duracion_minutos = :duracion_minutos,
             monto_cobrado = :monto_cobrado,
             estado = "Completada",
             completada_en = NOW()
         WHERE id = :id'
    );
    $actualizarSesion->execute([
        'notas_clinicas' => $notasClinicas,
        'duracion_minutos' => $duracionMinutos,
        'monto_cobrado' => $montoCobrado,
        'id' => $id,
    ]);

    $actualizarCita = $conexion->prepare(
        'UPDATE citas SET estado = "Atendida" WHERE id = :citaId'
    );
    $actualizarCita->execute(['citaId' => $sesion['cita_id']]);

    $conexion->commit();

    responderOk(['id' => $id, 'citaId' => (int) $sesion['cita_id'], 'estado' => 'Completada']);
} catch (Throwable $error) {
    if ($conexion !== null && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    responderError('No fue posible completar la sesión.', 500);
}
