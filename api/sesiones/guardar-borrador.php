<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('POST');
manejarOptions();
exigirMetodo('POST');

$datos = leerJson();

if (!array_key_exists('citaId', $datos)) {
    responderError('El campo citaId es obligatorio.', 422);
}
$citaId = validarEnteroPositivo($datos['citaId'], 'citaId');

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();

    $consultaCita = $conexion->prepare('SELECT estado FROM citas WHERE id = :id');
    $consultaCita->execute(['id' => $citaId]);
    $cita = $consultaCita->fetch();

    if ($cita === false) {
        responderError('El campo citaId no existe.', 422);
    }
    if ($cita['estado'] === 'Cancelada') {
        responderError('No se puede crear una sesión para una cita cancelada.', 409);
    }

    $consultaSesion = $conexion->prepare(
        'SELECT id, notas_clinicas, duracion_minutos, monto_cobrado, estado
         FROM sesiones WHERE cita_id = :citaId'
    );
    $consultaSesion->execute(['citaId' => $citaId]);
    $sesionExistente = $consultaSesion->fetch();

    if ($sesionExistente !== false && $sesionExistente['estado'] === 'Completada') {
        responderError('No se puede modificar una sesión completada.', 409);
    }

    $notasClinicas = array_key_exists('notasClinicas', $datos)
        ? textoOpcionalHelper($datos, 'notasClinicas')
        : ($sesionExistente['notas_clinicas'] ?? null);

    if (array_key_exists('duracionMinutos', $datos) && $datos['duracionMinutos'] !== null) {
        $duracionMinutos = validarEnteroPositivo($datos['duracionMinutos'], 'duracionMinutos', 600);
    } else {
        $duracionMinutos = $sesionExistente['duracion_minutos'] ?? 50;
    }

    if (array_key_exists('montoCobrado', $datos) && $datos['montoCobrado'] !== null) {
        $montoCobrado = validarMontoDecimal($datos['montoCobrado'], 'montoCobrado');
    } elseif (array_key_exists('montoCobrado', $datos)) {
        $montoCobrado = null;
    } else {
        $montoCobrado = $sesionExistente['monto_cobrado'] ?? null;
    }

    $consulta = $conexion->prepare(
        'INSERT INTO sesiones (cita_id, notas_clinicas, duracion_minutos, monto_cobrado, estado)
         VALUES (:cita_id, :notas_clinicas, :duracion_minutos, :monto_cobrado, "Borrador")
         ON DUPLICATE KEY UPDATE
            notas_clinicas = VALUES(notas_clinicas),
            duracion_minutos = VALUES(duracion_minutos),
            monto_cobrado = VALUES(monto_cobrado)'
    );
    $consulta->execute([
        'cita_id' => $citaId,
        'notas_clinicas' => $notasClinicas,
        'duracion_minutos' => $duracionMinutos,
        'monto_cobrado' => $montoCobrado,
    ]);

    $idSesion = $sesionExistente !== false ? (int) $sesionExistente['id'] : (int) $conexion->lastInsertId();
    $codigo = $sesionExistente !== false ? 200 : 201;

    responderOk(['id' => $idSesion, 'estado' => 'Borrador'], $codigo);
} catch (Throwable $error) {
    responderError('No fue posible guardar el borrador de la sesión.', 500);
}
