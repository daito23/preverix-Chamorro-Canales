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

encabezado('Plan R01', 'plan.php', 'Valida y acepta el plan que propone el agente.');
?>
<details class="como-funciona">
    <summary>¿Cómo funciona?</summary>
    <p>Ruta B: el agente de Visual Studio Code (servidor MCP de solo lectura) propone el plan en JSON y usted lo pega aquí.
    El código lo valida: citas obligatorias, pertinencia y confianza separadas, 5 a 8 pasos y los 6 hitos de R01.</p>
    <p>Si pasa, revise la propuesta y pulse «Aceptar plan»: sus pasos se guardan como acciones «pendiente».
       El agente nunca escribe en la base.</p>
</details>

<?php if ($mensaje): ?><div class="aviso ok"><?= e($mensaje) ?> <a href="reporte.php">Ver reporte R01</a></div><?php endif; ?>

<?php if ($plan): ?>
<section class="bloque">
    <h2>Propuesta válida · revísela antes de aceptar</h2>
    <?php render_pasos($plan['plan_r01']); ?>
    <p><b>Vacíos que limitan el plan:</b> <?= e(implode(' · ', $plan['vacios_que_limitan_el_plan']) ?: 'ninguno') ?></p>
    <p class="advertencia"><?= e($plan['advertencia']) ?></p>
    <form method="post" class="acciones">
        <input type="hidden" name="json" value="<?= e($json) ?>">
        <input type="hidden" name="accion" value="aceptar">
        <button type="submit">Aceptar plan</button>
        <a class="boton secundario" href="plan.php">Descartar</a>
    </form>
</section>
<?php endif; ?>

<div class="columna-form">
    <?php if ($errores): ?>
        <div class="aviso error">Plan rechazado por la validación en código:
            <ul><?php foreach ($errores as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="post" class="formulario" novalidate>
        <input type="hidden" name="accion" value="validar">
        <label<?= $errores ? ' class="con-error"' : '' ?>>JSON del plan R01 <span class="nota-campo">copiado del chat del agente</span>
            <textarea name="json" rows="10" class="monoespaciado"><?= e($json) ?></textarea>
        </label>
        <button type="submit">Validar plan</button>
    </form>
</div>

<?php if ($guardado): ?>
<h2>Último plan aceptado</h2>
<p class="chico">Aceptado el <?= e($guardado['aceptado_en']) ?> · <?= count($guardado['pasos']) ?> pasos</p>
<?php render_pasos($guardado['pasos'], true); ?>
<p class="advertencia"><b><?= e($guardado['advertencia']) ?></b></p>
<p class="acciones"><a class="boton" href="reporte.php">Ver y exportar el reporte R01</a></p>
<?php endif; ?>

<?php
/** Cada paso del plan como una tarjeta numerada. */
function render_pasos(array $pasos, bool $guardados = false): void
{
    echo '<ol class="pasos" style="list-style:none;padding:0">';
    foreach ($pasos as $p) {
        $citas = is_array($p['afirmaciones_citadas']) ? implode(', ', $p['afirmaciones_citadas']) : $p['afirmaciones_citadas'];
        echo '<li class="paso-tarjeta' . ($p['es_verificacion'] ? ' verificacion' : '') . '">'
           . '<span class="paso-numero">' . (int) $p['paso'] . '</span><div>'
           . '<p class="paso-accion">' . e($p['accion']) . '</p>'
           . '<div class="paso-meta"><span>' . e($p['cargo_o_canal'])
           . ($p['simulado'] ? ' <span class="simulado">Simulado</span>' : '') . '</span>'
           . '<span class="etiqueta' . ($p['es_verificacion'] ? ' fuerte' : '') . '">' . ($p['es_verificacion'] ? 'Verificación' : 'Acción') . '</span>'
           . ($guardados ? '<span class="etiqueta">' . e($p['estado']) . '</span>' : '')
           . '</div><div class="paso-meta" style="margin-top:8px">'
           . '<span>Pertinencia: <b>' . e($p['pertinencia']) . '</b></span>'
           . '<span>Confianza: ' . insignia_evidencia((string) $p['confianza']) . '</span>'
           . '<span>Citas: <span class="codigo">' . e($citas) . '</span></span>'
           . '</div></div></li>';
    }
    echo '</ol>';
}
pie();
