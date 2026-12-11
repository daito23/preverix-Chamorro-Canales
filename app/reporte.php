<?php
// P8 · Reporte R01 imprimible: ficha, mapa, vacíos, plan aceptado con citas y advertencia.
// Exportar: Imprimir (Ctrl+P) → Guardar como PDF → docs/reporte-r01.pdf

require_once __DIR__ . '/../lib/vista.php';
require_once __DIR__ . '/../lib/auditor.php';
require_once __DIR__ . '/../lib/plan-validador.php';
require_once __DIR__ . '/../lib/expediente-service.php';

$exp = obtener_expediente_activo();
$r = auditar();
$plan = ultimo_plan();
$celdas = [];
foreach ($r['celdas'] as $c) {
    $celdas[$c['familia']][$c['nivel']] = $c;
}

encabezado('Reporte R01', 'reporte.php', 'Todo el caso en una página lista para imprimir.');
?>
<p class="no-imprimir acciones"><button onclick="window.print()">Imprimir / Guardar como PDF</button></p>
<details class="como-funciona no-imprimir">
    <summary>¿Cómo funciona?</summary>
    <p>En el diálogo de impresión elija «Guardar como PDF» y guárdelo como docs/reporte-r01.pdf.</p>
</details>

<p class="ayuda">Generado el <?= e(date('Y-m-d H:i')) ?>. Los registros con código DEMO- son simulados.</p>

<h2>1. Ficha del expediente</h2>
<?php if ($exp): ?>
<table class="tabla datos">
    <tr><th>Cliente</th><td><?= e($exp['cliente']) ?></td></tr>
    <tr><th>País</th><td><?= e($exp['pais']) ?></td></tr>
    <tr><th>Oferta</th><td><?= e($exp['oferta']) ?></td></tr>
    <tr><th>Ruta</th><td><?= e($exp['ruta']) ?></td></tr>
    <tr><th>Objetivo</th><td><?= e($exp['objetivo']) ?></td></tr>
</table>
<?php endif; ?>

<h2>2. Mapa familia × nivel</h2>
<p class="leyenda">
    <span class="insignia cel-ok">Con evidencia del cliente</span>
    <span class="insignia cel-par">Evidencia parcial</span>
    <span class="insignia cel-sug">Solo sugerida</span>
    <span class="insignia cel-sin">Sin evidencia</span>
    <span class="insignia cel-na">No aplica</span>
</p>
<table class="tabla mapa">
    <thead><tr><th>Familia / nivel</th><?php foreach (NIVELES as $n): ?><th><?= e($n) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach (FAMILIAS as $f): ?>
        <tr><th><?= e($f) ?></th>
        <?php foreach (NIVELES as $n): $c = $celdas[$f][$n] ?? null; ?>
            <td class="<?= $c ? clase_estado_celda($c['estado']) : '' ?>">
                <?= $c ? '<b>' . e($c['estado']) . '</b><br><small>' . (int) $c['cargos'] . ' cargo(s) · ' . (int) $c['afirmaciones'] . ' afirmación(es)</small>' : '—' ?>
            </td>
        <?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h2>3. Vacíos</h2>
<?php if ($r['cierre']): ?>
    <p><b><?= e($r['cierre']) ?></b></p>
<?php else: ?>
    <ul><?php foreach ($r['vacios'] as $v): ?>
        <li><b><?= e($v['celda']) ?></b> · <?= e($v['estado']) ?>: <?= e($v['motivo']) ?> <i>Tarea:</i> <?= e($v['tarea']) ?></li>
    <?php endforeach; ?></ul>
<?php endif; ?>

<h2>4. Plan R01 aceptado</h2>
<?php if (!$plan): ?>
    <p class="vacio">Aún no hay un plan aceptado. Impórtelo en P7.</p>
<?php else: ?>
    <p class="ayuda">Aceptado el <?= e($plan['aceptado_en']) ?>. Pertinencia = utilidad del paso para vender FRP; confianza = estado de evidencia de la afirmación citada.</p>
    <table class="tabla">
        <thead><tr><th>#</th><th>Acción</th><th>Cargo o canal</th><th>Pertinencia</th><th>Confianza</th><th>Citas</th><th>Tipo</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($plan['pasos'] as $p): ?>
            <tr><td><?= (int) $p['paso'] ?></td><td><?= e($p['accion']) ?></td>
                <td><?= e($p['cargo_o_canal']) ?><?= $p['simulado'] ? ' <span class="simulado">Simulado</span>' : '' ?></td>
                <td><?= e($p['pertinencia']) ?></td><td><?= e($p['confianza']) ?></td>
                <td><span class="codigo"><?= e($p['afirmaciones_citadas']) ?></span></td>
                <td><?= $p['es_verificacion'] ? 'Verificación' : 'Acción' ?></td><td><?= e($p['estado']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php $vac = json_decode((string) $plan['vacios_que_limitan'], true) ?: []; ?>
    <p><b>Vacíos que limitan el plan:</b> <?= e(implode(' · ', $vac) ?: 'ninguno declarado') ?></p>
    <p class="advertencia"><b><?= e($plan['advertencia']) ?></b></p>
<?php endif; ?>
<?php pie(); ?>
