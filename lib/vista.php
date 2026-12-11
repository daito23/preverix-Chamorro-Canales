<?php
// PREVERIX · Ayudas de presentación: escape, insignias y plantilla común.

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/entorno.php';

const ESTADOS_EVIDENCIA = [
    'Confirmado por el cliente',
    'Declarado por el profesional',
    'Corroborado por fuentes independientes',
    'Reportado por tercero',
    'Sugerido por PREVERIX',
    'Pendiente o en conflicto',
    'Validado por el usuario',
];
const ESTADOS_VIGENCIA = ['Vigente con evidencia', 'Vigencia pendiente', 'Histórico'];
const FAMILIAS = ['Compras de bienes', 'Contratos', 'Materiales y almacenes'];
const NIVELES  = ['Gerencia', 'Jefatura/Superintendencia', 'Profesional'];

function e(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

// Clase CSS por estado de evidencia (INV-5: «Sugerido» nunca se ve como un hecho)
function clase_evidencia(string $estado): string
{
    return [
        'Confirmado por el cliente'              => 'ev-confirmado',
        'Declarado por el profesional'           => 'ev-declarado',
        'Corroborado por fuentes independientes' => 'ev-corroborado',
        'Reportado por tercero'                  => 'ev-tercero',
        'Sugerido por PREVERIX'                  => 'ev-sugerido',
        'Pendiente o en conflicto'               => 'ev-conflicto',
        'Validado por el usuario'                => 'ev-validado',
    ][$estado] ?? 'ev-otro';
}

function insignia_evidencia(string $estado): string
{
    $icono = [
        'Confirmado por el cliente'              => '✔',
        'Sugerido por PREVERIX'                  => '◇',
        'Pendiente o en conflicto'               => '⏳',
        'Corroborado por fuentes independientes' => '✔✔',
        'Validado por el usuario'                => '☑',
        'Declarado por el profesional'           => '✎',
        'Reportado por tercero'                  => 'ℹ',
    ][$estado] ?? '';
    $extra = $estado === 'Sugerido por PREVERIX' ? ' · inferencia, no es un hecho' : '';
    return '<span class="insignia ' . clase_evidencia($estado) . '"><span class="insignia-icono" aria-hidden="true">' . $icono
         . '</span>' . e($estado) . e($extra) . '</span>';
}

function insignia_vigencia(string $vigencia): string
{
    $clase = ['Vigente con evidencia' => 'vg-vigente', 'Vigencia pendiente' => 'vg-pendiente', 'Histórico' => 'vg-historico'][$vigencia] ?? '';
    $icono = ['Vigente con evidencia' => '●', 'Vigencia pendiente' => '⏳', 'Histórico' => '↺'][$vigencia] ?? '';
    return '<span class="insignia ' . $clase . '"><span class="insignia-icono" aria-hidden="true">' . $icono . '</span>'
         . e($vigencia) . '</span>';
}

function etiqueta_simulado(bool $simulado): string
{
    return $simulado ? '<span class="simulado">Simulado</span>' : '<span class="real">Real · fuente oficial</span>';
}

/** Íconos simples del menú (SVG en línea, sin librerías externas). */
function icono(string $nombre, int $tam = 20): string
{
    $trazos = [
        'inicio'     => '<path d="M3.5 11 12 4l8.5 7"/><path d="M5.5 9.5V20h13V9.5"/><path d="M10 20v-5h4v5"/>',
        'ficha'      => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'directorio' => '<circle cx="9" cy="8" r="3.2"/><path d="M3.5 19c.8-3.2 3-5 5.5-5s4.7 1.8 5.5 5"/><path d="M16 5.5a3 3 0 0 1 0 5.6M18 14.5c1.3.8 2.2 2.4 2.5 4.5"/>',
        'registrar'  => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
        'extraer'    => '<path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4z"/><path d="M18 15l.8 1.9 1.7.6-1.7.7L18 20l-.8-1.8-1.7-.7 1.7-.6z"/>',
        'mapa'       => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
        'plan'       => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2"/>',
        'reporte'    => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'cargo'      => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/>',
        'afirmacion' => '<path d="M20 12a8 8 0 0 1-11.6 7.1L4 20l1-4.2A8 8 0 1 1 20 12z"/><path d="M8.5 12l2.3 2.3 4.7-4.6"/>',
        'vacio'      => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4M11 8v3M11 14h.01"/>',
        'pasos'      => '<path d="M4 20h4v-5h4v-5h4V5h4"/>',
    ][$nombre] ?? '';
    return '<svg class="icono" viewBox="0 0 24 24" width="' . $tam . '" height="' . $tam . '" fill="none" stroke="currentColor"'
         . ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $trazos . '</svg>';
}

/**
 * Plantilla común: menú lateral fijo + título + una sola frase corta.
 */
function encabezado(string $titulo, string $activa, string $frase = '', bool $mostrar_titulo = true): void
{
    $menu = [
        'inicio.php'           => ['Inicio', 'inicio'],
        'ficha-expediente.php' => ['Ficha', 'ficha'],
        'directorio.php'       => ['Directorio', 'directorio'],
        'afirmacion.php'       => ['Registrar', 'registrar'],
        'extraer.php'          => ['Extraer IA', 'extraer'],
        'auditoria.php'        => ['Mapa', 'mapa'],
        'plan.php'             => ['Plan', 'plan'],
        'reporte.php'          => ['Reporte', 'reporte'],
    ];
    echo "<!DOCTYPE html>\n<html lang=\"es\">\n<head>\n<meta charset=\"utf-8\">\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($titulo) . ' · PREVERIX</title>';
    echo '<link rel="stylesheet" href="assets/estilos.css">';
    echo "</head>\n<body>\n<aside class=\"lateral\">"
       . '<div class="lateral-cabeza"><a class="marca" href="inicio.php"><span class="marca-logo" aria-hidden="true">P</span>PREVERIX</a>'
       . '<button type="button" class="boton-menu" aria-label="Abrir menú" aria-expanded="false" aria-controls="menu-principal">☰</button></div>'
       . '<nav id="menu-principal" aria-label="Menú principal">';
    foreach ($menu as $archivo => [$texto, $nombre_icono]) {
        $actual = $archivo === $activa ? ' class="activa" aria-current="page"' : '';
        echo '<a href="' . e($archivo) . '"' . $actual . '>' . icono($nombre_icono) . '<span>' . e($texto) . '</span></a>';
    }
    echo '</nav><p class="lateral-pie">Minera Las Bambas</p>'
       . "</aside>\n<main>\n";
    if ($mostrar_titulo) {
        echo '<header class="cabecera"><h1>' . e($titulo) . '</h1>';
        if ($frase !== '') {
            echo '<p class="intro">' . e($frase) . '</p>';
        }
        echo "</header>\n";
    }
}

function pie(): void
{
    echo "<footer>PREVERIX · El agente propone, la persona confirma y el código escribe · Los registros «Simulado» (DEMO-) son ficticios.</footer>\n</main>\n";
    // Tablas anchas: se desplazan dentro de su caja. Botón ☰: abre y cierra el menú en celular.
    echo "<script>document.querySelectorAll('table.tabla').forEach(function (t) {"
       . " var caja = document.createElement('div'); caja.className = 'tabla-caja';"
       . " t.parentNode.insertBefore(caja, t); caja.appendChild(t); });"
       . " var b = document.querySelector('.boton-menu'); if (b) { b.addEventListener('click', function () {"
       . " var abierto = document.body.classList.toggle('menu-abierto'); b.setAttribute('aria-expanded', abierto ? 'true' : 'false'); }); }"
       . "</script>\n";
    echo "</body>\n</html>";
}
