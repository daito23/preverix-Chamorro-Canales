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
        'Pendiente o en conflicto'               => '⚠',
        'Corroborado por fuentes independientes' => '✔✔',
        'Validado por el usuario'                => '☑',
        'Declarado por el profesional'           => '✎',
        'Reportado por tercero'                  => '↗',
    ][$estado] ?? '';
    $extra = $estado === 'Sugerido por PREVERIX' ? ' · inferencia, no es un hecho' : '';
    return '<span class="insignia ' . clase_evidencia($estado) . '">' . $icono . ' ' . e($estado) . $extra . '</span>';
}

function insignia_vigencia(string $vigencia): string
{
    $clase = ['Vigente con evidencia' => 'vg-vigente', 'Vigencia pendiente' => 'vg-pendiente', 'Histórico' => 'vg-historico'][$vigencia] ?? '';
    return '<span class="insignia ' . $clase . '">' . e($vigencia) . '</span>';
}

function etiqueta_simulado(bool $simulado): string
{
    return $simulado ? '<span class="simulado">Simulado</span>' : '<span class="real">Real · fuente oficial</span>';
}

/** Íconos simples del menú (SVG en línea, sin librerías externas). */
function icono_menu(string $nombre): string
{
    $trazos = [
        'ficha'      => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'directorio' => '<circle cx="9" cy="8" r="3.2"/><path d="M3.5 19c.8-3.2 3-5 5.5-5s4.7 1.8 5.5 5"/><path d="M16 5.5a3 3 0 0 1 0 5.6M18 14.5c1.3.8 2.2 2.4 2.5 4.5"/>',
        'registrar'  => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
        'extraer'    => '<path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4z"/><path d="M18 15l.8 1.9 1.7.6-1.7.7L18 20l-.8-1.8-1.7-.7 1.7-.6z"/>',
        'mapa'       => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
        'plan'       => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2"/>',
        'reporte'    => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
    ][$nombre] ?? '';
    return '<svg class="icono" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"'
         . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $trazos . '</svg>';
}

/**
 * Plantilla común. $frase: una línea, al inicio de la página, que dice para qué sirve.
 */
function encabezado(string $titulo, string $activa, string $frase = ''): void
{
    $menu = [
        'ficha-expediente.php' => ['Ficha', 'ficha', 'P1 · Ficha de expediente'],
        'directorio.php'       => ['Directorio', 'directorio', 'P2 · Directorio de cargos y personas'],
        'afirmacion.php'       => ['Registrar', 'registrar', 'P4 · Registrar afirmación'],
        'extraer.php'          => ['Extraer IA', 'extraer', 'P5 · Extraer afirmaciones con IA'],
        'auditoria.php'        => ['Mapa', 'mapa', 'P6 · Auditor de vacíos y mapa'],
        'plan.php'             => ['Plan', 'plan', 'P7 · Importar plan R01'],
        'reporte.php'          => ['Reporte', 'reporte', 'Reporte R01 imprimible'],
    ];
    echo "<!DOCTYPE html>\n<html lang=\"es\">\n<head>\n<meta charset=\"utf-8\">\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($titulo) . ' · PREVERIX</title>';
    echo '<link rel="stylesheet" href="assets/estilos.css">';
    echo "</head>\n<body>\n<header class=\"barra\"><div class=\"barra-interior\">"
       . '<a class="marca" href="directorio.php"><span class="marca-punto" aria-hidden="true"></span>PREVERIX</a>'
       . '<nav aria-label="Menú principal">';
    foreach ($menu as $archivo => [$texto, $icono, $descripcion]) {
        $actual = $archivo === $activa ? ' class="activa" aria-current="page"' : '';
        echo '<a href="' . e($archivo) . '"' . $actual . ' title="' . e($descripcion) . '">'
           . icono_menu($icono) . '<span>' . e($texto) . '</span></a>';
    }
    echo "</nav></div></header>\n<main>\n<h1>" . e($titulo) . "</h1>\n";
    if ($frase !== '') {
        echo '<p class="intro">' . e($frase) . "</p>\n";
    }
}

function pie(): void
{
    echo "</main>\n<footer>PREVERIX PMV · El agente consulta y propone; la persona confirma; el código escribe · Los registros «Simulado» (DEMO-) son ficticios.</footer>\n";
    // Las tablas anchas se desplazan dentro de su propia caja (celular).
    echo "<script>document.querySelectorAll('table.tabla').forEach(function (t) {"
       . " var caja = document.createElement('div'); caja.className = 'tabla-caja';"
       . " t.parentNode.insertBefore(caja, t); caja.appendChild(t); });</script>\n";
    echo "</body>\n</html>";
}
