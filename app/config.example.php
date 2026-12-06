<?php
// PREVERIX · Configuración de ejemplo (SIN credenciales reales).
// 1. Copie este archivo como app/config.php
// 2. Escriba sus datos de MySQL de XAMPP.
// app/config.php está en .gitignore: nunca se sube al repositorio.

return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'preverix',
    'db_user' => 'root',
    'db_pass' => '',          // XAMPP trae root sin contraseña; ponga la suya si la cambió
];
