<?php
// P2 · Directorio: cargos y personas con filtros por familia, nivel,
// estado de evidencia y vigencia. Muestra cargos sin titular y personas sin
// cargo (INV-3), la etiqueta «Simulado» (INV-8) y lo «Sugerido por PREVERIX»
// con un estilo distinto al de un hecho (INV-5).

require_once __DIR__ . '/../lib/vista.php';

$pdo = obtener_conexion();

// ---- Filtros (solo se aceptan valores de las listas cerradas) ----
$f_familia   = in_array($_GET['familia'] ?? '', FAMILIAS, true) ? $_GET['familia'] : '';
$f_nivel     = in_array($_GET['nivel'] ?? '', NIVELES, true) ? $_GET['nivel'] : '';
$f_evidencia = in_array($_GET['evidencia'] ?? '', ESTADOS_EVIDENCIA, true) ? $_GET['evidencia'] : '';
$f_vigencia  = in_array($_GET['vigencia'] ?? '', ESTADOS_VIGENCIA, true) ? $_GET['vigencia'] : '';
$f_ocupacion = ($_GET['ocupacion'] ?? '') === 'sin' ? 'sin' : '';
$filtra_claims = $f_evidencia !== '' || $f_vigencia !== '';

// ---- Afirmaciones vigentes (no históricas), filtradas por estado y vigencia ----
$sql = 'SELECT c.*, f.codigo AS fuente_codigo, f.es_simulada AS fuente_simulada
          FROM claim c JOIN fuente f ON f.id = c.id_fuente
         WHERE c.es_historico = 0';
$params = [];
if ($f_evidencia !== '') { $sql .= ' AND c.estado_evidencia = :ev'; $params[':ev'] = $f_evidencia; }
if ($f_vigencia !== '')  { $sql .= ' AND c.estado_vigencia = :vg';  $params[':vg'] = $f_vigencia; }
$sql .= ' ORDER BY c.codigo_claim';
$st = $pdo->prepare($sql);
$st->execute($params);
$claims_org = $claims_cargo = $claims_persona = [];
foreach ($st->fetchAll() as $c) {
    if ($c['id_cargo'])       { $claims_cargo[$c['id_cargo']][] = $c; }
    elseif ($c['id_persona']) { $claims_persona[$c['id_persona']][] = $c; }
    else                      { $claims_org[] = $c; }
}

// ---- Cargos (con titular vigente o sin titular) ----
$sql = "SELECT k.*,
               (SELECT GROUP_CONCAT(CONCAT(p.codigo_demo, ' · ', p.nombre_display) SEPARATOR '; ')
                  FROM vinculo v JOIN persona p ON p.id = v.id_persona
                 WHERE v.id_cargo = k.id AND v.es_vigente = 1) AS titulares,
               (SELECT GROUP_CONCAT(p.codigo_demo SEPARATOR ', ')
                  FROM vinculo v JOIN persona p ON p.id = v.id_persona
                 WHERE v.id_cargo = k.id AND v.es_vigente = 0) AS anteriores
          FROM cargo k WHERE 1 = 1";
$params = [];
if ($f_familia !== '') { $sql .= ' AND k.familia = :fa'; $params[':fa'] = $f_familia; }
if ($f_nivel !== '')   { $sql .= ' AND k.nivel = :ni';   $params[':ni'] = $f_nivel; }
$sql .= " ORDER BY FIELD(k.familia, 'Compras de bienes', 'Contratos', 'Materiales y almacenes'),
                   FIELD(k.nivel, 'Gerencia', 'Jefatura/Superintendencia', 'Profesional'), k.codigo";
$st = $pdo->prepare($sql);
$st->execute($params);
$cargos = [];
foreach ($st->fetchAll() as $k) {
    if ($f_ocupacion === 'sin' && $k['titulares'] !== null) { continue; }
    if ($filtra_claims && empty($claims_cargo[$k['id']])) { continue; }
    $cargos[$k['familia']][$k['nivel']][] = $k;
}

// ---- Personas (con o sin cargo conocido) ----
$sql = "SELECT p.*,
               (SELECT GROUP_CONCAT(CONCAT(k.titulo_original, IF(v.es_vigente = 1, '', ' (anterior)')) SEPARATOR '; ')
                  FROM vinculo v JOIN cargo k ON k.id = v.id_cargo
                 WHERE v.id_persona = p.id) AS cargos,
               (SELECT COUNT(*) FROM vinculo v JOIN cargo k ON k.id = v.id_cargo
                 WHERE v.id_persona = p.id
                   AND (:fa1 = '' OR k.familia = :fa2) AND (:ni1 = '' OR k.nivel = :ni2)) AS coincide_cargo
          FROM persona p ORDER BY p.codigo_demo";
$st = $pdo->prepare($sql);
$st->execute([':fa1' => $f_familia, ':fa2' => $f_familia, ':ni1' => $f_nivel, ':ni2' => $f_nivel]);
$personas = [];
foreach ($st->fetchAll() as $p) {
    $sin_cargo = $p['cargos'] === null;
    if ($f_ocupacion === 'sin' && !$sin_cargo) { continue; }
    if (($f_familia !== '' || $f_nivel !== '') && (int) $p['coincide_cargo'] === 0) { continue; }
    if ($filtra_claims && empty($claims_persona[$p['id']])) { continue; }
    $personas[] = $p;
}

$org = $pdo->query('SELECT * FROM organizacion LIMIT 1')->fetch();
$mostrar_org = $f_familia === '' && $f_nivel === '' && $f_ocupacion === '' && (!$filtra_claims || $claims_org);

/** Estado de mayor certeza entre las afirmaciones (diseño, componente 3). */
function mejor_estado(array $claims): ?string
{
    $jerarquia = ['Confirmado por el cliente', 'Corroborado por fuentes independientes', 'Declarado por el profesional',
                  'Reportado por tercero', 'Validado por el usuario', 'Sugerido por PREVERIX', 'Pendiente o en conflicto'];
    $estados = array_column($claims, 'estado_evidencia');
    foreach ($jerarquia as $estado) {
        if (in_array($estado, $estados, true)) {
            return $estado;
        }
    }
    return null;
}

/** Insignia consolidada: un solo sello con el mejor estado. */
function insignia_consolidada(array $claims): string
{
    $estado = mejor_estado($claims);
    return $estado === null ? '<span class="insignia ev-sin">Sin evidencia</span>' : insignia_evidencia($estado);
}

/** Color del borde superior de la tarjeta según su mejor estado. */
function clase_tarjeta(array $claims): string
{
    $estado = mejor_estado($claims);
    if ($estado === null) { return 'sin-evidencia'; }
    if (in_array($estado, ['Confirmado por el cliente', 'Corroborado por fuentes independientes'], true)) { return 'con-confirmado'; }
    return $estado === 'Sugerido por PREVERIX' ? 'con-sugerido' : '';
}

function lista_claims(array $claims): void
{
    if (!$claims) { echo '<p class="vacio">Sin afirmaciones registradas.</p>'; return; }
    echo '<ul class="claims">';
    foreach ($claims as $c) {
        $clase = $c['estado_evidencia'] === 'Sugerido por PREVERIX' ? ' class="es-sugerido"' : '';
        echo '<li' . $clase . '><span class="codigo">' . e($c['codigo_claim']) . ' v' . (int) $c['numero_version'] . '</span> ';
        echo '<b>' . e($c['atributo']) . ':</b> ' . e($c['texto']) . '<br>';
        echo insignia_evidencia($c['estado_evidencia']) . ' ' . insignia_vigencia($c['estado_vigencia']);
        echo ' <small>fuente ' . e($c['fuente_codigo']) . ($c['fuente_simulada'] ? ' (simulada)' : '') . '</small></li>';
    }
    echo '</ul>';
}

encabezado('Directorio', 'directorio.php', 'Cargos y personas del cliente, con su mejor evidencia.');
?>
<form method="get" class="filtros" aria-label="Filtros">
    <select name="familia" aria-label="Familia"><option value="">Todas las familias</option>
        <?php foreach (FAMILIAS as $v): ?><option value="<?= e($v) ?>" <?= $v === $f_familia ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <select name="nivel" aria-label="Nivel"><option value="">Todos los niveles</option>
        <?php foreach (NIVELES as $v): ?><option value="<?= e($v) ?>" <?= $v === $f_nivel ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <select name="evidencia" aria-label="Estado de evidencia"><option value="">Toda evidencia</option>
        <?php foreach (ESTADOS_EVIDENCIA as $v): ?><option value="<?= e($v) ?>" <?= $v === $f_evidencia ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <select name="vigencia" aria-label="Vigencia"><option value="">Toda vigencia</option>
        <?php foreach (ESTADOS_VIGENCIA as $v): ?><option value="<?= e($v) ?>" <?= $v === $f_vigencia ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <select name="ocupacion" aria-label="Ocupación">
        <option value="">Toda ocupación</option>
        <option value="sin" <?= $f_ocupacion === 'sin' ? 'selected' : '' ?>>Sin titular / sin cargo</option>
    </select>
    <button type="submit">Filtrar</button>
    <a class="boton secundario" href="directorio.php">Limpiar</a>
</form>

<p class="leyenda">
    <?= insignia_evidencia('Confirmado por el cliente') ?>
    <?= insignia_evidencia('Reportado por tercero') ?>
    <?= insignia_evidencia('Sugerido por PREVERIX') ?>
    <?= insignia_evidencia('Pendiente o en conflicto') ?>
    <span class="simulado">Simulado</span>
</p>

<?php if ($mostrar_org && $org): ?>
<h2>Organización</h2>
<div class="rejilla">
    <details class="cargo-tarjeta <?= e(clase_tarjeta($claims_org)) ?>">
        <summary>
            <span class="cargo-titulo"><?= e($org['razon_social']) ?> <?= etiqueta_simulado(false) ?></span>
            <span class="cargo-area"><?= e($org['nombre_comercial']) ?> · <?= e($org['dominio_oficial']) ?></span>
            <span class="cargo-pie"><?= insignia_consolidada($claims_org) ?><span class="ver-mas">Ver más</span></span>
        </summary>
        <div class="cargo-cuerpo">
            <div class="datos-linea">
                <span>Alias ES: <b><?= e($org['nombre_es']) ?></b></span>
                <span>Alias EN: <b><?= e($org['nombre_en']) ?></b></span>
            </div>
            <?php lista_claims($claims_org); ?>
            <p><a href="detalle.php?tipo=organizacion&id=<?= (int) $org['id'] ?>">Ver evidencia completa →</a></p>
        </div>
    </details>
</div>
<?php endif; ?>

<?php $lista_cargos = $cargos ? array_merge(...array_map(fn ($n) => array_merge(...array_values($n)), array_values($cargos))) : []; ?>
<h2>Cargos (<?= count($lista_cargos) ?>)</h2>
<?php if (!$lista_cargos): ?><p class="vacio">Ningún cargo coincide con los filtros (eso no prueba que no exista).</p><?php endif; ?>
<div class="rejilla">
    <?php foreach ($lista_cargos as $k): $cc = $claims_cargo[$k['id']] ?? []; ?>
        <details class="cargo-tarjeta <?= e(clase_tarjeta($cc)) ?>">
            <summary>
                <span class="cargo-titulo"><?= e($k['titulo_original']) ?></span>
                <span class="cargo-area"><?= e($k['familia']) ?> · <?= e($k['nivel']) ?></span>
                <span class="cargo-pie"><?= insignia_consolidada($cc) ?><span class="ver-mas">Ver más</span></span>
            </summary>
            <div class="cargo-cuerpo">
                <div class="datos-linea">
                    <span><span class="codigo"><?= e($k['codigo']) ?></span> <?= etiqueta_simulado((bool) $k['es_simulado']) ?></span>
                    <?php if ($k['titulo_es']): ?><span>Traducción (<?= e($k['idioma']) ?>): <b><?= e($k['titulo_es']) ?></b></span><?php endif; ?>
                    <span>Titular: <?= $k['titulares'] ? '<b>' . e($k['titulares']) . '</b>' : '<span class="sin-dato">Sin titular</span>' ?></span>
                    <?php if ($k['anteriores']): ?><span>Anteriores: <?= e($k['anteriores']) ?></span><?php endif; ?>
                    <span>Autoridad de compra: <b><?= e($k['autoridad_compra']) ?></b>
                        <?php if ($k['nivel'] === 'Gerencia' && $k['autoridad_compra'] === 'pendiente'): ?>
                            <span class="advertencia">No se supone autoridad de compra por jerarquía.</span>
                        <?php endif; ?></span>
                </div>
                <?php lista_claims($cc); ?>
                <p><a href="detalle.php?tipo=cargo&id=<?= (int) $k['id'] ?>">Ver evidencia completa →</a></p>
            </div>
        </details>
    <?php endforeach; ?>
</div>

<h2>Personas (<?= count($personas) ?>)</h2>
<?php if (!$personas): ?><p class="vacio">Ninguna persona coincide con los filtros.</p><?php endif; ?>
<div class="rejilla">
    <?php foreach ($personas as $p): $cp = $claims_persona[$p['id']] ?? []; ?>
        <details class="cargo-tarjeta <?= e(clase_tarjeta($cp)) ?>">
            <summary>
                <span class="cargo-titulo"><?= e($p['nombre_display']) ?></span>
                <span class="cargo-area"><?= $p['cargos'] ? e($p['cargos']) : '<span class="sin-dato">Sin cargo conocido</span>' ?></span>
                <span class="cargo-pie"><?= insignia_consolidada($cp) ?><span class="ver-mas">Ver más</span></span>
            </summary>
            <div class="cargo-cuerpo">
                <div class="datos-linea">
                    <span><span class="codigo"><?= e($p['codigo_demo']) ?></span> <?= etiqueta_simulado((bool) $p['es_simulada']) ?></span>
                </div>
                <?php lista_claims($cp); ?>
                <p><a href="detalle.php?tipo=persona&id=<?= (int) $p['id'] ?>">Ver evidencia completa →</a></p>
            </div>
        </details>
    <?php endforeach; ?>
</div>
<?php pie(); ?>
