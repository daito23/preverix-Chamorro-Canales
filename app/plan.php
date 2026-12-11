<?php
// P7 · Importar plan R01 (Ruta B).
// El agente de VS Code entrega el plan en JSON; la persona lo pega aquí.
// lib/plan-validador.php lo valida en código. Solo si pasa se muestra con
// el botón «Aceptar plan»; al aceptar, la aplicación guarda los pasos como
// acciones «pendiente». El agente nunca escribe en la base.

require_once __DIR__ . '/../lib/vista.php';
require_once __DIR__ . '/../lib/plan-validador.php';

$json = (string) ($_POST['json'] ?? '');
$errores = [];
$plan = null;
$mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Acepta el JSON con o sin las comillas de bloque de código que agrega el chat.
    $json = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($json)));
    [$plan, $errores] = validar_plan_r01($json);
    if ($plan && ($_POST['accion'] ?? '') === 'aceptar') {
        try {
            $id = guardar_plan_aceptado($plan, $json);
            header('Location: plan.php?aceptado=' . $id);
            exit;
        } catch (Throwable $ex) {
            $errores[] = 'No se pudo guardar: ' . mensaje_error_seguro($ex);
            $plan = null;
        }
    }
}
if (isset($_GET['aceptado'])) {
    $mensaje = 'Plan aceptado y guardado. Sus pasos quedaron como acciones «pendiente».';
}
$guardado = ultimo_plan();

encabezado('P7 · Importar plan R01', 'plan.php',
    'Pegue el plan que propone el agente: el código lo valida y usted decide si lo acepta.');
?>
<details class="como-funciona">
    <summary>¿Cómo funciona?</summary>
    <p>Ruta B: el plan lo propone el agente de Visual Studio Code (servidor MCP de solo lectura). Pegue aquí su JSON.
    El código lo valida antes de mostrarlo: citas obligatorias, pertinencia y confianza separadas, 5 a 8 pasos y los 6 hitos de R01.</p>
    <p>Si pasa la validación, revise la propuesta y pulse «Aceptar plan»: sus pasos se guardan como acciones «pendiente».
       El agente nunca escribe en la base.</p>
</details>

<?php if ($mensaje): ?><div class="aviso ok"><?= e($mensaje) ?> <a href="reporte.php">Ver reporte R01</a></div><?php endif; ?>
<?php if ($errores): ?>
    <div class="aviso error"><b>Plan rechazado por la validación en código:</b>
        <ul><?php foreach ($errores as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if ($plan): ?>
<section class="bloque">
    <h2>Propuesta válida · revísela antes de aceptar</h2>
    <?php render_pasos($plan['plan_r01']); ?>
    <p><b>Vacíos que limitan el plan:</b> <?= e(implode(' · ', $plan['vacios_que_limitan_el_plan']) ?: 'ninguno') ?></p>
    <p class="advertencia"><?= e($plan['advertencia']) ?></p>
    <form method="post">
        <input type="hidden" name="json" value="<?= e($json) ?>">
        <input type="hidden" name="accion" value="aceptar">
        <p class="acciones">
            <button type="submit">Aceptar plan</button>
            <a class="boton secundario" href="plan.php">Descartar</a>
        </p>
    </form>
</section>
<?php endif; ?>

<form method="post" class="formulario" novalidate>
    <input type="hidden" name="accion" value="validar">
    <label<?= $errores ? ' class="con-error"' : '' ?>>JSON del plan R01 <span class="nota-campo">copiado del chat del agente</span>
        <textarea name="json" rows="12" class="monoespaciado"><?= e($json) ?></textarea>
        <?php if ($errores): ?><small class="error-campo">Revise los errores indicados arriba y vuelva a validar.</small><?php endif; ?>
    </label>
    <button type="submit">Validar plan</button>
</form>

<?php if ($guardado): ?>
<h2>Último plan aceptado (<?= e($guardado['aceptado_en']) ?>)</h2>
<?php render_pasos($guardado['pasos'], true); ?>
<p><a class="boton" href="reporte.php">Ver y exportar el reporte R01</a></p>
<?php endif; ?>

<?php
function render_pasos(array $pasos, bool $guardados = false): void
{
    echo '<table class="tabla"><thead><tr><th>#</th><th>Acción</th><th>Cargo o canal</th><th>Pertinencia</th>'
       . '<th>Confianza (estado de evidencia)</th><th>Citas</th><th>Tipo</th>' . ($guardados ? '<th>Estado</th>' : '') . '</tr></thead><tbody>';
    foreach ($pasos as $p) {
        $citas = is_array($p['afirmaciones_citadas']) ? implode(', ', $p['afirmaciones_citadas']) : $p['afirmaciones_citadas'];
        echo '<tr><td>' . (int) $p['paso'] . '</td><td>' . e($p['accion']) . '</td><td>' . e($p['cargo_o_canal'])
           . ($p['simulado'] ? ' <span class="simulado">Simulado</span>' : '') . '</td>'
           . '<td>' . e($p['pertinencia']) . '</td><td>' . insignia_evidencia($p['confianza']) . '</td>'
           . '<td><span class="codigo">' . e($citas) . '</span></td>'
           . '<td>' . ($p['es_verificacion'] ? '<b>Verificación</b>' : 'Acción') . '</td>'
           . ($guardados ? '<td>' . e($p['estado']) . '</td>' : '') . '</tr>';
    }
    echo '</tbody></table>';
}
pie();
