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

function encabezado(string $titulo, string $activa): void
{
    $menu = [
        'ficha-expediente.php' => 'P1 · Ficha de expediente',
        'directorio.php'       => 'P2 · Directorio',
        'afirmacion.php'       => 'P4 · Registrar afirmación',
        'extraer.php'          => 'P5 · Extraer',
        'auditoria.php'        => 'P6 · Auditor y mapa',
        'plan.php'             => 'P7 · Plan R01',
        'reporte.php'          => 'Reporte R01',
    ];
    echo "<!DOCTYPE html>\n<html lang=\"es\">\n<head>\n<meta charset=\"utf-8\">\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($titulo) . ' · PREVERIX</title>';
    echo '<link rel="stylesheet" href="assets/estilos.css">';
    echo "</head>\n<body>\n<header class=\"barra\"><a class=\"marca\" href=\"directorio.php\">PREVERIX</a><nav>";
    foreach ($menu as $archivo => $texto) {
        $clase = $archivo === $activa ? ' class="activa"' : '';
        echo '<a href="' . $archivo . '"' . $clase . '>' . e($texto) . '</a>';
    }
    echo "</nav></header>\n<main>\n<h1>" . e($titulo) . "</h1>\n";
}

function pie(): void
{
    echo "</main>\n<footer>PREVERIX PMV · El agente consulta y propone; la persona confirma; el código escribe · Los registros «Simulado» (DEMO-) son ficticios.</footer>\n</body>\n</html>";
}
