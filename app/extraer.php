<?php
// P5 · Extraer afirmaciones (Día 4).
// 1) El usuario registra o elige la fuente y pega su texto.
// 2) El modelo propone afirmaciones en JSON (lib/ia-cliente.php).
// 3) El verificador en código decide (lib/verificador.php) y la base guarda.
// 4) La pantalla muestra lo aceptado con su estado y lo descartado con su motivo.

require_once __DIR__ . '/../lib/vista.php';
require_once __DIR__ . '/../lib/extraccion-service.php';

$pdo = obtener_conexion();
$errores = [];
$mensaje = '';
$resumen = null;

// ---- Registrar una fuente nueva ----
if (($_POST['accion'] ?? '') === 'fuente') {
    $f = array_map('trim', $_POST);
    $simulada = isset($f['es_simulada']) ? 1 : 0;
    if ($f['codigo'] === '' || $f['titulo'] === '') {
        $errores[] = 'Código y título de la fuente son obligatorios.';
    }
    if (!in_array($f['tipo'] ?? '', ['oficial del cliente', 'tercero', 'declaracion_propia', 'otro'], true)) {
        $errores[] = 'Elija el tipo de fuente.';
    }
    if (!$errores) {
        try {
            $pdo->prepare('INSERT INTO fuente (codigo, titulo, url, tipo, es_simulada, fecha_consulta, fecha_dato)
                           VALUES (?, ?, ?, ?, ?, CURDATE(), ?)')
                ->execute([$f['codigo'], $f['titulo'], $f['url'] ?: null, $f['tipo'], $simulada, $f['fecha_dato'] ?: null]);
            header('Location: extraer.php?fuente=' . $pdo->lastInsertId() . '&registrada=1');
            exit;
        } catch (PDOException $ex) {
            $errores[] = mensaje_error_seguro($ex);
        }
    }
}

// ---- Procesar un texto ----
if (($_POST['accion'] ?? '') === 'extraer') {
    try {
        $resumen = procesar_extraccion((int) ($_POST['id_fuente'] ?? 0), (string) ($_POST['texto'] ?? ''));
    } catch (Throwable $ex) {
        $errores[] = mensaje_error_seguro($ex);
    }
}

// ---- Ver una extracción anterior ----
if (!$resumen && isset($_GET['ver'])) {
    $resumen = resumen_extraccion((int) $_GET['ver']);
}

if (isset($_GET['registrada'])) {
    $mensaje = 'Fuente registrada. Ahora pegue su texto y pulse «Extraer afirmaciones».';
}
$fuenteElegida = (int) ($_POST['id_fuente'] ?? $_GET['fuente'] ?? 0);
$fuentes = $pdo->query('SELECT id, codigo, titulo, tipo, fecha_dato, es_simulada FROM fuente ORDER BY id DESC')->fetchAll();
$historial = $pdo->query('SELECT e.id, e.creado_en, f.codigo, e.version_prompt, e.proveedor, e.propuestas, e.aceptadas,
                                 e.descartadas, e.estado
                            FROM extraccion e JOIN fuente f ON f.id = e.id_fuente ORDER BY e.id DESC LIMIT 15')->fetchAll();
[$versionPrompt] = cargar_prompt_extractor();

function nombre_tipo(string $tipo): string
{
    return ['declaracion_propia' => 'declaración del profesional'][$tipo] ?? $tipo;
}

encabezado('P5 · Extraer afirmaciones', 'extraer.php',
    'Pegue el texto de una fuente: la IA propone afirmaciones y el código decide cuáles se guardan.');
?>
<details class="como-funciona">
    <summary>¿Cómo funciona?</summary>
    <p>La IA propone y el código decide. El modelo
    (<?= e(entorno('PROVEEDOR_IA', 'gemini')) ?> · prompt <b><?= e($versionPrompt) ?></b>) solo devuelve afirmaciones en JSON;
    el verificador (reglas VR-1 a VR-8, sin IA) decide qué entra y con qué estado.</p>
    <p>Pasos: 1) registre la fuente si no aparece en la lista; 2) elíjala y pegue su texto tal cual;
       3) pulse «Extraer afirmaciones» y revise lo aceptado y lo descartado con su motivo.</p>
</details>

<?php if ($mensaje): ?><div class="aviso ok"><?= e($mensaje) ?></div><?php endif; ?>
<?php if ($errores): ?>
    <div class="aviso error"><ul><?php foreach ($errores as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if ($resumen): $x = $resumen['extraccion']; ?>
<section class="bloque">
    <h2>Resultado de la extracción #<?= (int) $x['id'] ?></h2>
    <p>Fuente <b><?= e($x['fuente_codigo']) ?></b> (<?= e(nombre_tipo($x['fuente_tipo'])) ?>) ·
       modelo <?= e($x['proveedor'] . ' / ' . $x['modelo']) ?> · prompt <?= e($x['version_prompt']) ?> ·
       intentos <?= (int) $x['intentos'] ?> · estado <b><?= e($x['estado']) ?></b></p>
    <div class="contadores">
        <span class="contador">Propuestas por el modelo: <b><?= (int) $x['propuestas'] ?></b></span>
        <span class="contador ok">Aceptadas: <b><?= (int) $x['aceptadas'] ?></b></span>
        <span class="contador mal">Descartadas: <b><?= (int) $x['descartadas'] ?></b></span>
    </div>

    <?php if ($resumen['instrucciones']): ?>
        <div class="aviso error">
            <b>⚠ Instrucciones detectadas en la fuente (se reportan y NO se obedecen · VR-6):</b>
            <ul><?php foreach ($resumen['instrucciones'] as $i): ?><li>«<?= e($i) ?>»</li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <h3>Aceptadas (<?= count($resumen['aceptadas']) ?>)</h3>
    <?php if (!$resumen['aceptadas']): ?><p class="vacio">Ninguna afirmación nueva.</p><?php else: ?>
    <table class="tabla">
        <thead><tr><th>Código</th><th>Sujeto</th><th>Atributo</th><th>Valor</th><th>Texto literal</th><th>Estado y vigencia</th></tr></thead>
        <tbody>
        <?php foreach ($resumen['aceptadas'] as $c): ?>
            <tr>
                <td><?= e($c['codigo_claim']) ?></td>
                <td>
                    <?php if ($c['id_cargo']): ?>
                        <a href="detalle.php?tipo=cargo&id=<?= (int) $c['id_cargo'] ?>"><?= e($c['cargo_codigo'] . ' · ' . $c['cargo_titulo']) ?></a>
                    <?php elseif ($c['id_persona']): ?>
                        <a href="detalle.php?tipo=persona&id=<?= (int) $c['id_persona'] ?>"><?= e($c['persona_codigo'] . ' · ' . $c['persona_nombre']) ?></a>
                    <?php else: ?>
                        <a href="detalle.php?tipo=organizacion&id=1">Organización</a>
                    <?php endif; ?>
                </td>
                <td><?= e($c['atributo']) ?></td>
                <td class="<?= $c['estado_evidencia'] === 'Sugerido por PREVERIX' ? 'es-sugerido' : '' ?>">
                    <?= e($c['texto']) ?>
                    <?php if ($c['idioma'] === 'en'): ?><br><small>idioma en · traducción: <?= e($c['traduccion_es']) ?></small><?php endif; ?>
                </td>
                <td><small>«<?= e($c['texto_literal']) ?>»</small></td>
                <td><?= insignia_evidencia($c['estado_evidencia']) ?><br><?= insignia_vigencia($c['estado_vigencia']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <h3>Descartadas (<?= count($resumen['descartadas']) ?>)</h3>
    <?php if (!$resumen['descartadas']): ?><p class="vacio">Ninguna.</p><?php else: ?>
    <table class="tabla">
        <thead><tr><th>Regla</th><th>Motivo</th><th>Afirmación propuesta</th></tr></thead>
        <tbody>
        <?php foreach ($resumen['descartadas'] as $d): $a = json_decode((string) $d['afirmacion_json'], true); ?>
            <tr>
                <td><span class="insignia ev-conflicto"><?= e($d['regla']) ?></span></td>
                <td><?= e($d['motivo']) ?></td>
                <td><small><?= is_array($a) && isset($a['sujeto'])
                        ? e($a['sujeto'] . ' · ' . $a['atributo'] . ': ' . $a['valor'])
                        : e(mb_substr((string) $d['afirmacion_json'], 0, 200)) ?></small></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <p class="acciones"><a class="boton" href="directorio.php">Ver en el directorio</a> <a class="boton secundario" href="extraer.php">Nueva extracción</a></p>
</section>
<?php endif; ?>

<form method="post" class="formulario" novalidate>
    <input type="hidden" name="accion" value="extraer">
    <label>Fuente * <span class="nota-campo">regístrela abajo si no aparece</span>
        <select name="id_fuente">
            <option value="">— Elija —</option>
            <?php foreach ($fuentes as $f): ?>
                <option value="<?= (int) $f['id'] ?>" <?= $fuenteElegida === (int) $f['id'] ? 'selected' : '' ?>>
                    <?= e($f['codigo'] . ' · ' . nombre_tipo($f['tipo']) . ' · ' . ($f['fecha_dato'] ?: 'sin fecha del dato') . ' · ' . $f['titulo']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Texto de la fuente * <span class="nota-campo">péguelo tal cual</span>
        <textarea name="texto" rows="7"><?= e($_POST['texto'] ?? '') ?></textarea>
    </label>
    <button type="submit">Extraer afirmaciones</button>
</form>

<details class="bloque">
    <summary><b>Registrar una fuente nueva</b></summary>
    <form method="post" class="formulario" novalidate>
        <input type="hidden" name="accion" value="fuente">
        <label>Código * <input type="text" name="codigo" placeholder="DEMO-F-D"></label>
        <label>Título * <input type="text" name="titulo"></label>
        <label>Enlace <span class="nota-campo">obligatorio si la fuente es real</span> <input type="text" name="url"></label>
        <label>Tipo de fuente *
            <select name="tipo">
                <option value="">— Elija —</option>
                <option value="oficial del cliente">Oficial del cliente</option>
                <option value="declaracion_propia">Declaración del profesional</option>
                <option value="tercero">Tercero</option>
                <option value="otro">Otro</option>
            </select>
        </label>
        <label>Fecha del dato <span class="nota-campo">déjela vacía si la fuente no la tiene</span> <input type="date" name="fecha_dato"></label>
        <label class="casilla"><input type="checkbox" name="es_simulada" checked> Fuente simulada (código DEMO-)</label>
        <button type="submit">Registrar fuente</button>
    </form>
</details>

<?php if ($historial): ?>
<h2>Extracciones anteriores</h2>
<table class="tabla">
    <thead><tr><th>#</th><th>Fecha</th><th>Fuente</th><th>Prompt</th><th>Proveedor</th><th>Propuestas</th><th>Aceptadas</th><th>Descartadas</th><th>Estado</th></tr></thead>
    <tbody>
    <?php foreach ($historial as $h): ?>
        <tr><td><a href="extraer.php?ver=<?= (int) $h['id'] ?>"><?= (int) $h['id'] ?></a></td><td><?= e($h['creado_en']) ?></td>
            <td><?= e($h['codigo']) ?></td><td><?= e($h['version_prompt']) ?></td><td><?= e($h['proveedor']) ?></td>
            <td><?= (int) $h['propuestas'] ?></td><td><?= (int) $h['aceptadas'] ?></td><td><?= (int) $h['descartadas'] ?></td>
            <td><?= e($h['estado']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
<?php pie(); ?>
