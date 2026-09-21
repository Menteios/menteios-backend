<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('GET');
manejarOptions();
exigirMetodo('GET');

$idParam = $_GET['id'] ?? null;
$citaIdParam = $_GET['citaId'] ?? null;

if (($idParam === null) === ($citaIdParam === null)) {
    responderError('Debe indicar exactamente uno de los parámetros: id o citaId.', 400);
}

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();

    if ($idParam !== null) {
        $id = obtenerIdDeQuery('id');
        $consulta = $conexion->prepare(
            'SELECT
                s.id,
                s.cita_id AS citaId,
                c.paciente_id AS pacienteId,
                p.nombre AS pacienteNombre,
                DATE_FORMAT(c.fecha, "%Y-%m-%d") AS fecha,
                TIME_FORMAT(c.hora, "%H:%i") AS hora,
                s.notas_clinicas AS notasClinicas,
                s.duracion_minutos AS duracionMinutos,
                s.monto_cobrado AS montoCobrado,
                s.estado,
                s.completada_en AS completadaEn
             FROM sesiones s
             INNER JOIN citas c ON c.id = s.cita_id
             INNER JOIN pacientes p ON p.id = c.paciente_id
             WHERE s.id = :id'
        );
        $consulta->execute(['id' => $id]);
    } else {
        $citaId = validarEnteroPositivo($citaIdParam, 'citaId');
        $consulta = $conexion->prepare(
            'SELECT
                s.id,
                s.cita_id AS citaId,
                c.paciente_id AS pacienteId,
                p.nombre AS pacienteNombre,
                DATE_FORMAT(c.fecha, "%Y-%m-%d") AS fecha,
                TIME_FORMAT(c.hora, "%H:%i") AS hora,
                s.notas_clinicas AS notasClinicas,
                s.duracion_minutos AS duracionMinutos,
                s.monto_cobrado AS montoCobrado,
                s.estado,
                s.completada_en AS completadaEn
             FROM sesiones s
             INNER JOIN citas c ON c.id = s.cita_id
             INNER JOIN pacientes p ON p.id = c.paciente_id
             WHERE s.cita_id = :citaId'
        );
        $consulta->execute(['citaId' => $citaId]);
    }

    $sesion = $consulta->fetch();
    if ($sesion === false) {
        responderError('Aún no existe sesión para esta cita.', 404);
    }

    $sesion['montoCobrado'] = $sesion['montoCobrado'] !== null ? (float) $sesion['montoCobrado'] : null;

    responderOk($sesion);
} catch (Throwable $error) {
    responderError('No fue posible consultar la sesión.', 500);
}
