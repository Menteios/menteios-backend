<?php

declare(strict_types=1);

/**
 * Crea y devuelve una conexión PDO con la base de datos Menteios.
 */
function obtenerConexion(): PDO
{
    $host = '127.0.0.1';
    $puerto = '3306';
    $baseDatos = 'menteios';
    $usuario = 'root';
    $contrasena = '';

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $puerto,
        $baseDatos
    );

    try {
        return new PDO($dsn, $usuario, $contrasena, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $error) {
        throw new RuntimeException(
            'No fue posible conectar con la base de datos.',
            0,
            $error
        );
    }
}