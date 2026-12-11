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

encabezado('Mapa y vacíos', 'auditoria.php', 'Qué áreas tienen evidencia y qué falta investigar.');
?>
<details class="como-funciona">
    <summary>¿Cómo funciona?</summary>
    <p>El auditor es código sin IA: cuenta las afirmaciones vigentes de cada celda de la matriz F y decide su estado
    con reglas fijas. Cada vacío trae su motivo y una tarea correctiva. Última auditoría: <?= e($r['fecha'] ?? '') ?>.</p>
</details>

<?php if ($simular): ?>
    <div class="aviso error"><b>SIMULACIÓN (prueba A2):</b> se trata como si todas las celdas que aplican tuvieran evidencia del cliente.
        La base no se modifica. <a href="auditoria.php">Volver a la auditoría real</a></div>
<?php endif; ?>

<p class="leyenda">
    <span class="insignia cel-ok">Con evidencia del cliente</span>
    <span class="insignia cel-par">Evidencia parcial</span>
    <span class="insignia cel-sug">Solo sugerida</span>
    <span class="insignia cel-sin">Sin evidencia</span>
    <span class="insignia cel-na">No aplica</span>
</p>

<div class="mapa-rejilla" role="table" aria-label="Mapa familia por nivel">
    <span class="mapa-esquina" aria-hidden="true"></span>
    <?php foreach (NIVELES as $n): ?><span class="mapa-cabeza" role="columnheader"><?= e($n) ?></span><?php endforeach; ?>
    <?php foreach (FAMILIAS as $f): ?>
        <span class="mapa-familia" role="rowheader"><?= e($f) ?></span>
        <?php foreach (NIVELES as $n): $c = $celdas[$f][$n] ?? null; ?>
            <?php if (!$c): ?><span class="mapa-cuadro cel-na" role="cell"><span class="mapa-nivel"><?= e($n) ?></span>—</span><?php continue; endif; ?>
            <?php $etiqueta = $c['estado'] !== ESTADO_NO_APLICA ? 'a' : 'span'; ?>
            <<?= $etiqueta ?> class="mapa-cuadro <?= e(clase_estado_celda($c['estado'])) ?>" role="cell"
                <?= $etiqueta === 'a' ? 'href="directorio.php?familia=' . e(urlencode($f)) . '&amp;nivel=' . e(urlencode($n)) . '"' : '' ?>>
                <span class="mapa-nivel"><?= str_replace('/', '/<wbr>', e($n)) ?></span>
                <span class="mapa-estado"><?= e($c['estado']) ?></span>
                <?php if ($c['estado'] !== ESTADO_NO_APLICA): ?>
                    <span class="mapa-numero"><?= (int) $c['cargos'] ?></span>
                    <span class="mapa-sub"><?= (int) $c['cargos'] === 1 ? 'cargo' : 'cargos' ?></span>
                <?php endif; ?>
            </<?= $etiqueta ?>>
        <?php endforeach; ?>
    <?php endforeach; ?>
</div>

<h2>Vacíos (<?= (int) $r['total_vacios'] ?>)</h2>
<?php if ($r['cierre']): ?>
    <div class="aviso ok"><b><?= e($r['cierre']) ?></b></div>
<?php else: ?>
    <div class="vacios">
        <?php foreach ($r['vacios'] as $v): ?>
            <article class="vacio-tarjeta<?= $v['estado'] === ESTADO_SIN ? ' cel-sin-borde' : '' ?>">
                <h3><?= e($v['celda']) ?></h3>
                <p><span class="etiqueta"><?= e($v['estado']) ?></span></p>
                <p><?= e($v['motivo']) ?></p>
                <p class="tarea"><b>Tarea:</b> <?= e($v['tarea']) ?></p>
                <?php if ($v['consultas']): ?>
                    <details><summary>Consultas previstas</summary><?= e(implode(' · ', $v['consultas'])) ?></details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<p class="acciones">
    <a class="boton" href="auditoria.php">Volver a auditar</a>
    <a class="boton secundario" href="auditoria.php?simular=1">Simular cobertura total (A2)</a>
    <a class="boton secundario" href="api/auditoria.php" target="_blank">Ver JSON</a>
</p>

<?php if ($informes): ?>
<details class="bloque">
    <summary>Informes guardados por n8n (<?= count($informes) ?>)</summary>
    <?php foreach ($informes as $i): ?>
        <p class="chico"><?= e($i['creado_en']) ?> · origen <?= e($i['origen']) ?></p>
        <p style="white-space: pre-line"><?= e($i['texto']) ?></p>
    <?php endforeach; ?>
</details>
<?php endif; ?>
<?php pie(); ?>
