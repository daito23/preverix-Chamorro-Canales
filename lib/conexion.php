<?php
// PREVERIX · Conexión PDO única (singleton).
// Credenciales en app/config.php (no versionado). Consultas siempre preparadas.

function obtener_conexion(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $ruta_config = __DIR__ . '/../app/config.php';
    if (!is_file($ruta_config)) {
        http_response_code(500);
        exit('Falta app/config.php. Copie app/config.example.php como app/config.php y escriba sus credenciales.');
    }
    $cfg = require $ruta_config;

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $cfg['db_host'], $cfg['db_port'] ?? 3306, $cfg['db_name']);

    $pdo = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // todo error de la base es una excepción
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,                    // sentencias preparadas reales
    ]);
    // Modo estricto también para la sesión de la aplicación.
    $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    return $pdo;
}
