<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/helpers.php';

enviarCors('GET');
manejarOptions();
exigirMetodo('GET');

require_once __DIR__ . '/../../config/database.php';

try {
    $conexion = obtenerConexion();
    $consulta = $conexion->query(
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
         ORDER BY c.fecha DESC, c.hora DESC'
    );
    $sesiones = $consulta->fetchAll();

    foreach ($sesiones as &$sesion) {
        $sesion['montoCobrado'] = $sesion['montoCobrado'] !== null ? (float) $sesion['montoCobrado'] : null;
    }
    unset($sesion);

    responderOk($sesiones);
} catch (Throwable $error) {
    responderError('No fue posible consultar las sesiones.', 500);
}
