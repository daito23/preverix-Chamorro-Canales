<?php
// P1 · Ficha de expediente: crea y edita el expediente del caso.
// Valida en el formulario los campos obligatorios; la base los exige además
// (NOT NULL + CHECK ck_expediente_campos) y solo admite un expediente activo.

require_once __DIR__ . '/../lib/vista.php';
require_once __DIR__ . '/../lib/expediente-service.php';

$pdo = obtener_conexion();
$errores = [];
$mensaje = '';
$datos = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['accion'] ?? '') === 'cerrar') {
        // Cierra el expediente activo para poder crear uno nuevo (no borra nada).
        $pdo->prepare("UPDATE expediente SET estado = 'cerrado' WHERE id = ? AND estado = 'activo'")
            ->execute([(int) $_POST['id']]);
        header('Location: ficha-expediente.php?cerrado=1');
        exit;
    }

    $datos = array_map('strval', $_POST);
    $errores = validar_expediente($datos);
    if (!$errores) {
        try {
            $era_nuevo = obtener_expediente_activo() === null;
            guardar_expediente($datos);
            header('Location: ficha-expediente.php?ok=' . ($era_nuevo ? 'creado' : 'editado'));
            exit;
        } catch (PDOException $ex) {
            $errores['base'] = mensaje_error_seguro($ex);
        }
    }
}

$expediente = obtener_expediente_activo();
if (!$datos) {
    $datos = $expediente ?? ['cliente' => '', 'pais' => '', 'oferta' => '', 'ruta' => 'R00 → R01', 'objetivo' => ''];
}
if (($_GET['ok'] ?? '') === 'creado') {
    $mensaje = 'Expediente creado. Se generaron las 9 celdas de la matriz.';
} elseif (($_GET['ok'] ?? '') === 'editado') {
    $mensaje = 'Cambios guardados.';
} elseif (isset($_GET['cerrado'])) {
    $mensaje = 'El expediente anterior quedó cerrado. Puede crear uno nuevo.';
}

encabezado('P1 · Ficha de expediente', 'ficha-expediente.php',
    'Define el caso: cliente, país, oferta y objetivo de la investigación.');
?>
<p class="ayuda">
    <?= $expediente
        ? 'Modo edición: existe un expediente activo (creado el ' . e($expediente['creado_en']) . ').'
        : 'Modo creación: no hay expediente activo.' ?>
</p>

<?php if ($mensaje): ?><div class="aviso ok"><?= e($mensaje) ?></div><?php endif; ?>
<?php if ($errores): ?>
    <div class="aviso error">
        No se guardó. Corrija <?= count($errores) ?> campo(s):
        <ul><?php foreach ($errores as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="post" class="formulario" novalidate>
    <?php
    $campos = [
        'cliente'  => ['Cliente *', 'text'],
        'pais'     => ['País *', 'text'],
        'oferta'   => ['Oferta *', 'textarea'],
        'objetivo' => ['Objetivo *', 'textarea'],
        'ruta'     => ['Ruta *', 'text'],
    ];
    foreach ($campos as $campo => [$etiqueta, $tipo]):
        $clase = isset($errores[$campo]) ? ' class="con-error"' : '';
    ?>
        <label<?= $clase ?>><?= e($etiqueta) ?>
            <?php if ($tipo === 'textarea'): ?>
                <textarea name="<?= $campo ?>" rows="2"><?= e($datos[$campo] ?? '') ?></textarea>
            <?php else: ?>
                <input type="text" name="<?= $campo ?>" value="<?= e($datos[$campo] ?? '') ?>">
            <?php endif; ?>
            <?php if (isset($errores[$campo])): ?><small class="error-campo"><?= e($errores[$campo]) ?></small><?php endif; ?>
        </label>
    <?php endforeach; ?>

    <fieldset class="fijos">
        <legend>Decisiones fijas del D0 (no editables)</legend>
        Profundidad: <b>estándar</b> · Modo: <b>desde cero</b> · Formato del reporte: <b>PDF</b>
    </fieldset>

    <button type="submit"><?= $expediente ? 'Guardar cambios' : 'Crear expediente' ?></button>
</form>

<?php if ($expediente): ?>
    <h2>Matriz de investigación (sección F del D0)</h2>
    <table class="tabla matriz">
        <thead><tr><th>Familia / nivel</th><?php foreach (NIVELES as $n): ?><th><?= e($n) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php
        $celdas = [];
        foreach (celdas_matriz((int) $expediente['id']) as $c) {
            $celdas[$c['familia']][$c['nivel']] = $c;
        }
        foreach (FAMILIAS as $f): ?>
            <tr><th><?= e($f) ?></th>
            <?php foreach (NIVELES as $n): $c = $celdas[$f][$n] ?? null; ?>
                <td class="<?= $c && !$c['aplica'] ? 'no-aplica' : ($c && $c['es_critica'] ? 'critica' : '') ?>">
                    <?php if (!$c): ?>—
                    <?php elseif (!$c['aplica']): ?>No aplica
                    <?php else: ?>
                        <?= $c['codigo'] ? '<b>' . e($c['codigo']) . '</b> · ' : '' ?>prioridad <?= e($c['prioridad']) ?><br>
                        <small><?= e(str_replace('_', ' ', $c['estado_investigacion'])) ?></small>
                    <?php endif; ?>
                </td>
            <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <form method="post" class="cerrar" onsubmit="return confirm('¿Cerrar el expediente activo? No se borra nada; podrá crear uno nuevo.');">
        <input type="hidden" name="accion" value="cerrar">
        <input type="hidden" name="id" value="<?= (int) $expediente['id'] ?>">
        <button type="submit" class="secundario">Cerrar expediente y empezar uno nuevo</button>
    </form>
<?php endif; ?>
<?php pie(); ?>
