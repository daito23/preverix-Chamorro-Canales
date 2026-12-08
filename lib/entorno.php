<?php
// PREVERIX · Lectura del archivo .env (claves de API).
// El .env vive en la raíz del repositorio y está en .gitignore: nunca se sube.

function entorno(string $clave, ?string $porDefecto = null): ?string
{
    static $valores = null;
    if ($valores === null) {
        $valores = [];
        $ruta = __DIR__ . '/../.env';
        if (is_file($ruta)) {
            foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
                $linea = trim($linea);
                if ($linea === '' || $linea[0] === '#' || !str_contains($linea, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $linea, 2);
                $valores[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }
    $v = $valores[$clave] ?? getenv($clave);
    return ($v === false || $v === null || $v === '') ? $porDefecto : $v;
}
