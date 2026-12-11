<?php
// P4 · Registrar o corregir afirmación.
// INV-1: sin fuente no se guarda (validación aquí + NOT NULL/FK en la base).
// INV-6: corregir crea una versión nueva y deja la anterior como histórica.

require_once __DIR__ . '/../lib/vista.php';
require_once __DIR__ . '/../lib/claim-service.php';
require_once __DIR__ . '/../lib/expediente-service.php';

$pdo = obtener_conexion();
$errores = [];

// ¿Modo corrección?
$corregir = null;
if (isset($_REQUEST['corregir'])) {
    $st = $pdo->prepare('SELECT * FROM claim WHERE id = ?');
    $st->execute([(int) $_REQUEST['corregir']]);
    $corregir = $st->fetch() ?: null;
}

// Objetivo de la afirmación: organizacion | cargo:ID | persona:ID
$objetivo = $_POST['objetivo'] ?? '';
if ($objetivo === '' && isset($_GET['tipo'])) {
    $objetivo = $_GET['tipo'] === 'organizacion' ? 'organizacion' : ($_GET['tipo'] . ':' . (int) ($_GET['id'] ?? 0));
}

$datos = [
    'objetivo'         => $objetivo,
    'atributo'         => $_POST['atributo'] ?? ($corregir['atributo'] ?? ''),
    'texto'            => $_POST['texto'] ?? ($corregir['texto'] ?? ''),
    'id_fuente'        => $_POST['id_fuente'] ?? ($corregir['id_fuente'] ?? ''),
    'estado_evidencia' => $_POST['estado_evidencia'] ?? ($corregir['estado_evidencia'] ?? ''),
    'estado_vigencia'  => $_POST['estado_vigencia'] ?? ($corregir['estado_vigencia'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Traducir el objetivo elegido a id_cargo / id_persona
    $datos['id_cargo'] = $datos['id_persona'] = null;
    if (preg_match('/^(cargo|persona):(\d+)$/', $datos['objetivo'], $m)) {
        $datos[$m[1] === 'cargo' ? 'id_cargo' : 'id_persona'] = (int) $m[2];
    } elseif (!$corregir && $datos['objetivo'] !== 'organizacion') {
        $errores['objetivo'] = 'Elija a quién se refiere la afirmación.';
    }

    $errores += validar_claim($datos);
    $expediente = obtener_expediente_activo();
    if (!$expediente) {
        $errores['expediente'] = 'No hay expediente activo: créelo primero en P1.';
    }

    if (isset($errores['id_fuente'])) {
        registrar_rechazo('fuente ausente', 'Formulario P4: ' . mb_substr($datos['texto'], 0, 200),
            $corregir ? (int) $corregir['id'] : null);
    }

    if (!$errores) {
        try {
            $datos['id_expediente'] = $expediente['id'];
            $id_nuevo = $corregir ? corregir_claim((int) $corregir['id'], $datos) : registrar_claim($datos);
            $st = $pdo->prepare('SELECT id_cargo, id_persona FROM claim WHERE id = ?');
            $st->execute([$id_nuevo]);
            $c = $st->fetch();
            $destino = $c['id_cargo'] ? 'tipo=cargo&id=' . $c['id_cargo']
                     : ($c['id_persona'] ? 'tipo=persona&id=' . $c['id_persona'] : 'tipo=organizacion&id=1');
            header('Location: detalle.php?' . $destino . '&ok=1');
            exit;
        } catch (Throwable $ex) {
            $errores['base'] = mensaje_error_seguro($ex);
        }
    }
}

$fuentes  = $pdo->query('SELECT id, codigo, titulo, tipo, es_simulada FROM fuente ORDER BY es_simulada, codigo')->fetchAll();
$cargos   = $pdo->query('SELECT id, codigo, titulo_original FROM cargo ORDER BY codigo')->fetchAll();
$personas = $pdo->query('SELECT id, codigo_demo, nombre_display FROM persona ORDER BY codigo_demo')->fetchAll();

encabezado($corregir ? 'P4 · Corregir afirmación ' . $corregir['codigo_claim'] : 'P4 · Registrar afirmación', 'afirmacion.php',
    $corregir ? 'Corrige un dato: se guarda como versión nueva y la anterior queda en el historial.'
              : 'Registra un dato del cliente junto con la fuente que lo respalda.');
?>
<details class="como-funciona">
    <summary>¿Cómo funciona?</summary>
    <p>Toda afirmación necesita una fuente: sin fuente no se guarda (INV-1). Corregir nunca sobrescribe:
       crea una versión nueva y deja la anterior como histórica (INV-6).</p>
    <p>Regla de datos: si la afirmación es sobre un cargo o una persona simulados (DEMO-), use una fuente simulada.
       Nunca atribuya un dato inventado a una fuente real.</p>
</details>

<?php if ($corregir): ?>
    <p class="ayuda">Está corrigiendo <b><?= e($corregir['codigo_claim']) ?> v<?= (int) $corregir['numero_version'] ?></b>.
        Al guardar se crea la versión <?= (int) $corregir['numero_version'] + 1 ?> y la actual pasa a histórica.
        Nada se sobrescribe (INV-6).</p>
    <?php if ($corregir['es_historico']): ?>
        <div class="aviso error">Esta versión ya es histórica. Solo se corrige la versión vigente.</div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($errores): ?>
    <div class="aviso error">
        No se guardó la afirmación:
        <ul><?php foreach ($errores as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="post" class="formulario" novalidate>
    <?php if ($corregir): ?>
        <input type="hidden" name="corregir" value="<?= (int) $corregir['id'] ?>">
    <?php else: ?>
        <label<?= isset($errores['objetivo']) ? ' class="con-error"' : '' ?>>Se refiere a *
            <select name="objetivo">
                <option value="">— Elija —</option>
                <option value="organizacion" <?= $datos['objetivo'] === 'organizacion' ? 'selected' : '' ?>>Organización (Las Bambas)</option>
                <optgroup label="Cargos">
                    <?php foreach ($cargos as $k): $v = 'cargo:' . $k['id']; ?>
                        <option value="<?= $v ?>" <?= $datos['objetivo'] === $v ? 'selected' : '' ?>><?= e($k['codigo'] . ' · ' . $k['titulo_original']) ?></option>
                    <?php endforeach; ?>
                </optgroup>
                <optgroup label="Personas">
                    <?php foreach ($personas as $p): $v = 'persona:' . $p['id']; ?>
                        <option value="<?= $v ?>" <?= $datos['objetivo'] === $v ? 'selected' : '' ?>><?= e($p['codigo_demo'] . ' · ' . $p['nombre_display']) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            </select>
            <?php if (isset($errores['objetivo'])): ?><small class="error-campo"><?= e($errores['objetivo']) ?></small><?php endif; ?>
        </label>
    <?php endif; ?>

    <label<?= isset($errores['atributo']) ? ' class="con-error"' : '' ?>>Atributo *
        <input type="text" name="atributo" value="<?= e($datos['atributo']) ?>" placeholder="título, función, vínculo, canal…">
        <?php if (isset($errores['atributo'])): ?><small class="error-campo"><?= e($errores['atributo']) ?></small><?php endif; ?>
    </label>

    <label<?= isset($errores['texto']) ? ' class="con-error"' : '' ?>>Valor de la afirmación *
        <textarea name="texto" rows="3"><?= e($datos['texto']) ?></textarea>
        <?php if (isset($errores['texto'])): ?><small class="error-campo"><?= e($errores['texto']) ?></small><?php endif; ?>
    </label>

    <label<?= isset($errores['id_fuente']) ? ' class="con-error"' : '' ?>>Fuente * <span class="nota-campo">obligatoria (INV-1)</span>
        <select name="id_fuente">
            <option value="">— Sin fuente —</option>
            <?php foreach ($fuentes as $f): ?>
                <option value="<?= (int) $f['id'] ?>" <?= (string) $datos['id_fuente'] === (string) $f['id'] ? 'selected' : '' ?>>
                    <?= e($f['codigo'] . ' · ' . $f['titulo'] . ' · ' . $f['tipo']) ?><?= $f['es_simulada'] ? ' · Simulado' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($errores['id_fuente'])): ?><small class="error-campo"><?= e($errores['id_fuente']) ?></small><?php endif; ?>
    </label>

    <label<?= isset($errores['estado_evidencia']) ? ' class="con-error"' : '' ?>>Estado de evidencia *
        <select name="estado_evidencia">
            <option value="">— Elija —</option>
            <?php foreach (ESTADOS_EVIDENCIA as $v): ?><option <?= $v === $datos['estado_evidencia'] ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <?php if (isset($errores['estado_evidencia'])): ?><small class="error-campo"><?= e($errores['estado_evidencia']) ?></small><?php endif; ?>
    </label>

    <label<?= isset($errores['estado_vigencia']) ? ' class="con-error"' : '' ?>>Vigencia *
        <select name="estado_vigencia">
            <option value="">— Elija —</option>
            <?php foreach (ESTADOS_VIGENCIA as $v): ?><option <?= $v === $datos['estado_vigencia'] ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <?php if (isset($errores['estado_vigencia'])): ?><small class="error-campo"><?= e($errores['estado_vigencia']) ?></small><?php endif; ?>
    </label>

    <button type="submit"><?= $corregir ? 'Guardar como versión nueva' : 'Registrar afirmación' ?></button>
</form>
<?php pie(); ?>
