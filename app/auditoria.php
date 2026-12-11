<?php
// P6 · Auditor de vacíos y mapa familia × nivel (Día 5).
// El estado de cada celda lo decide lib/auditor.php (código, sin IA).

require_once __DIR__ . '/../lib/vista.php';
require_once __DIR__ . '/../lib/auditor.php';

$simular = isset($_GET['simular']);
$r = auditar($simular);
$informes = [];
try {
    $informes = obtener_conexion()->query('SELECT * FROM informe ORDER BY id DESC LIMIT 5')->fetchAll();
} catch (PDOException $ex) {
    // la tabla informe llega con database/dia5.sql
}

$celdas = [];
foreach ($r['celdas'] as $c) {
    $celdas[$c['familia']][$c['nivel']] = $c;
}

encabezado('P6 · Auditor de vacíos y mapa', 'auditoria.php',
    'Muestra qué celdas de la matriz tienen evidencia y qué falta investigar.');
?>
<details class="como-funciona">
    <summary>¿Cómo funciona?</summary>
    <p>El auditor es código sin IA: cuenta las afirmaciones vigentes de cada celda de la matriz F y decide su estado
    con reglas fijas. Cada vacío trae su motivo, una tarea correctiva y las consultas previstas.</p>
</details>
<p class="ayuda">Auditoría ejecutada el <?= e($r['fecha'] ?? '') ?>.</p>

<?php if ($simular): ?>
    <div class="aviso error"><b>SIMULACIÓN (prueba A2):</b> se trata como si todas las celdas que aplican tuvieran evidencia del cliente.
        La base no se modifica. <a href="auditoria.php">Volver a la auditoría real</a></div>
<?php endif; ?>

<h2>Mapa familia × nivel</h2>
<p class="leyenda">
    <b>Leyenda:</b>
    <span class="insignia cel-ok">Con evidencia del cliente</span>
    <span class="insignia cel-par">Evidencia parcial</span>
    <span class="insignia cel-sug">Solo sugerida</span>
    <span class="insignia cel-sin">Sin evidencia</span>
    <span class="insignia cel-na">No aplica</span>
    · Haga clic en una celda para ver sus cargos y su evidencia.
</p>
<table class="tabla mapa">
    <thead><tr><th>Familia / nivel</th><?php foreach (NIVELES as $n): ?><th><?= e($n) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach (FAMILIAS as $f): ?>
        <tr><th><?= e($f) ?></th>
        <?php foreach (NIVELES as $n): $c = $celdas[$f][$n] ?? null; ?>
            <?php if (!$c): ?><td>—</td><?php continue; endif; ?>
            <td class="<?= clase_estado_celda($c['estado']) ?>">
                <?php if ($c['estado'] !== ESTADO_NO_APLICA): ?>
                    <a href="directorio.php?familia=<?= urlencode($f) ?>&nivel=<?= urlencode($n) ?>">
                <?php endif; ?>
                <b><?= e($c['estado']) ?></b><br>
                <?php if ($c['codigo']): ?><span class="codigo"><?= e($c['codigo']) ?></span> <?php endif; ?>
                <?php if ($c['prioridad']): ?>prioridad <?= e($c['prioridad']) ?><br><?php endif; ?>
                <small><?= (int) $c['cargos'] ?> cargo(s) · <?= (int) $c['afirmaciones'] ?> afirmación(es)</small>
                <?php if ($c['estado'] !== ESTADO_NO_APLICA): ?></a><?php endif; ?>
            </td>
        <?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h2>Vacíos detectados (<?= (int) $r['total_vacios'] ?>)</h2>
<?php if ($r['cierre']): ?>
    <div class="aviso ok"><b><?= e($r['cierre']) ?></b></div>
<?php else: ?>
    <table class="tabla">
        <thead><tr><th>Celda</th><th>Estado</th><th>Motivo</th><th>Tarea correctiva</th><th>Consultas previstas (D0)</th></tr></thead>
        <tbody>
        <?php foreach ($r['vacios'] as $v): ?>
            <tr><td><b><?= e($v['celda']) ?></b></td><td><?= e($v['estado']) ?></td><td><?= e($v['motivo']) ?></td>
                <td><?= e($v['tarea']) ?></td><td><small><?= e(implode(' · ', $v['consultas'])) ?></small></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<p class="acciones">
    <a class="boton" href="auditoria.php">Volver a auditar</a>
    <a class="boton secundario" href="auditoria.php?simular=1">Simular que todas las celdas tienen evidencia (A2)</a>
    <a class="boton secundario" href="api/auditoria.php" target="_blank">Ver JSON del auditor</a>
</p>

<h2>Informes guardados por n8n</h2>
<?php if (!$informes): ?><p class="vacio">Aún no hay informes.</p><?php endif; ?>
<?php foreach ($informes as $i): ?>
    <div class="bloque"><small><?= e($i['creado_en']) ?> · origen <?= e($i['origen']) ?></small>
        <p style="white-space: pre-line"><?= e($i['texto']) ?></p></div>
<?php endforeach; ?>
<?php pie(); ?>
