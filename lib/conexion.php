<?php
// PREVERIX · Conexión PDO única (singleton).
// Credenciales en app/config.php (no versionado). Consultas siempre preparadas.
//
// S6 (Día 6): ningún error muestra rutas, consultas ni credenciales en pantalla.
// El detalle va al log de PHP; el usuario ve un mensaje genérico.

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    set_exception_handler(function (Throwable $ex): void {
        error_log('[PREVERIX] ' . get_class($ex) . ': ' . $ex->getMessage() . ' en ' . $ex->getFile() . ':' . $ex->getLine());
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!DOCTYPE html><meta charset="utf-8"><title>PREVERIX</title>'
           . '<p style="font-family:sans-serif;margin:40px">El servicio no está disponible en este momento. '
           . 'Intente de nuevo en unos minutos.</p>';
    });
}

/** Mensaje seguro para mostrar: los errores de base nunca se muestran tal cual. */
function mensaje_error_seguro(Throwable $ex): string
{
    if ($ex instanceof PDOException) {
        error_log('[PREVERIX] PDOException: ' . $ex->getMessage());
        return 'La base de datos rechazó la operación (el detalle quedó en el registro del servidor).';
    }
    return $ex->getMessage();   // mensajes propios de la aplicación (validaciones)
}

function obtener_conexion(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $ruta_config = __DIR__ . '/../app/config.php';
    if (!is_file($ruta_config)) {
        http_response_code(500);
        error_log('[PREVERIX] Falta app/config.php');
        exit('El servicio no está configurado.');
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
