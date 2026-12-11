<?php
// Inicio · portada: cifras del caso y guía de 4 pasos.
// Solo lectura: consultas SELECT simples; los vacíos los cuenta el auditor (sin IA), igual que el Mapa.

require_once __DIR__ . '/../lib/vista.php';
require_once __DIR__ . '/../lib/auditor.php';

$pdo = obtener_conexion();

/** Cuenta con una consulta SELECT; si la tabla aún no existe, devuelve null. */
function contar(PDO $pdo, string $sql): ?int
{
    try {
        return (int) $pdo->query($sql)->fetchColumn();
    } catch (PDOException $ex) {
        error_log('[PREVERIX] inicio: ' . $ex->getMessage());
        return null;
    }
}

$cargos       = contar($pdo, 'SELECT COUNT(*) FROM cargo');
$afirmaciones = contar($pdo, 'SELECT COUNT(*) FROM claim WHERE es_historico = 0');
$pasos        = contar($pdo, 'SELECT COUNT(*) FROM plan_paso WHERE id_plan = (SELECT MAX(id) FROM plan_r01)');
try {
    $vacios = (int) auditar()['total_vacios'];
} catch (Throwable $ex) {
    error_log('[PREVERIX] inicio: ' . $ex->getMessage());
    $vacios = null;
}

$cifras = [
    ['directorio.php', 'cargo',      $cargos,       'Cargos registrados', ''],
    ['directorio.php', 'afirmacion', $afirmaciones, 'Afirmaciones vigentes', ''],
    ['auditoria.php',  'vacio',      $vacios,       'Vacíos del mapa', $vacios ? 'alerta' : 'bien'],
    ['plan.php',       'pasos',      $pasos,        'Pasos del plan', ''],
];
$guia = [
    ['afirmacion.php', 'registrar',  'Registrar datos',             'Cada dato con su fuente'],
    ['directorio.php', 'directorio', 'Revisar directorio',          'Quién es quién y qué tan seguro'],
    ['auditoria.php',  'mapa',       'Ver vacíos en el mapa',       'Qué falta investigar'],
    ['plan.php',       'plan',       'Plan para la cotización',     'Pasos con citas'],
];

encabezado('Inicio', 'inicio.php', '', false);
?>
<section class="portada">
    <h1><?= e('PREVERIX · Minera Las Bambas') ?></h1>
    <p class="intro"><?= e('Encuentra a quién venderle, con datos comprobados') ?></p>
</section>

<div class="cifras">
    <?php foreach ($cifras as [$enlace, $nombre_icono, $numero, $texto, $clase]): ?>
        <a class="cifra <?= e($clase) ?>" href="<?= e($enlace) ?>">
            <span class="cifra-icono"><?= icono($nombre_icono, 24) ?></span>
            <span>
                <span class="cifra-numero"><?= $numero === null ? '—' : e((string) $numero) ?></span><br>
                <span class="cifra-texto"><?= e($texto) ?></span>
            </span>
        </a>
    <?php endforeach; ?>
</div>

<h2>Cómo usar PREVERIX</h2>
<nav class="guia" aria-label="Guía de 4 pasos">
    <?php foreach ($guia as $i => [$enlace, $nombre_icono, $titulo, $detalle]): ?>
        <?php if ($i > 0): ?><span class="flecha" aria-hidden="true">→</span><?php endif; ?>
        <a class="paso-guia" href="<?= e($enlace) ?>">
            <span class="numero"><?= $i + 1 ?></span>
            <span class="cifra-icono"><?= icono($nombre_icono, 28) ?></span>
            <b><?= e($titulo) ?></b>
            <span class="chico"><?= e($detalle) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php pie(); ?>
