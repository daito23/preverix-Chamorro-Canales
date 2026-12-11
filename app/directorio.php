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

/** Insignia consolidada de un cargo: estado de mayor certeza (diseño, componente 3). */
function insignia_consolidada(array $claims): string
{
    if (!$claims) {
        return '<span class="insignia ev-sin">Sin evidencia</span>';
    }
    $jerarquia = ['Confirmado por el cliente', 'Corroborado por fuentes independientes', 'Declarado por el profesional',
                  'Reportado por tercero', 'Validado por el usuario', 'Sugerido por PREVERIX', 'Pendiente o en conflicto'];
    $estados = array_column($claims, 'estado_evidencia');
    foreach ($jerarquia as $estado) {
        if (in_array($estado, $estados, true)) {
            return insignia_evidencia($estado);
        }
    }
    return '';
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

encabezado('P2 · Directorio', 'directorio.php',
    'Busca cargos y personas del cliente y ve con qué evidencia cuenta cada dato.');
?>
<form method="get" class="filtros">
    <label>Familia
        <select name="familia"><option value="">Todas</option>
            <?php foreach (FAMILIAS as $v): ?><option <?= $v === $f_familia ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select></label>
    <label>Nivel
        <select name="nivel"><option value="">Todos</option>
            <?php foreach (NIVELES as $v): ?><option <?= $v === $f_nivel ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select></label>
    <label>Estado de evidencia
        <select name="evidencia"><option value="">Todos</option>
            <?php foreach (ESTADOS_EVIDENCIA as $v): ?><option <?= $v === $f_evidencia ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select></label>
    <label>Vigencia
        <select name="vigencia"><option value="">Todas</option>
            <?php foreach (ESTADOS_VIGENCIA as $v): ?><option <?= $v === $f_vigencia ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select></label>
    <label>Ocupación
        <select name="ocupacion">
            <option value="">Todos</option>
            <option value="sin" <?= $f_ocupacion === 'sin' ? 'selected' : '' ?>>Cargos sin titular y personas sin cargo</option>
        </select></label>
    <button type="submit">Filtrar</button>
    <a class="boton secundario" href="directorio.php">Limpiar</a>
</form>

<p class="leyenda">
    <b>Leyenda:</b>
    <?= insignia_evidencia('Confirmado por el cliente') ?> hecho con fuente oficial ·
    <?= insignia_evidencia('Reportado por tercero') ?> lo dice otra fuente ·
    <?= insignia_evidencia('Sugerido por PREVERIX') ?> ·
    <?= insignia_evidencia('Pendiente o en conflicto') ?> ·
    <span class="simulado">Simulado</span> registro ficticio con código DEMO-
</p>

<?php if ($mostrar_org && $org): ?>
<section class="bloque">
    <h2>Organización <?= etiqueta_simulado(false) ?></h2>
    <p><b><?= e($org['razon_social']) ?></b> · nombre comercial «<?= e($org['nombre_comercial']) ?>» ·
       alias ES «<?= e($org['nombre_es']) ?>» · alias EN «<?= e($org['nombre_en']) ?>» ·
       dominio <?= e($org['dominio_oficial']) ?> ·
       <a href="detalle.php?tipo=organizacion&id=<?= (int) $org['id'] ?>">ver evidencia</a></p>
    <?php lista_claims($claims_org); ?>
</section>
<?php endif; ?>

<section class="bloque">
    <h2>Cargos</h2>
    <?php if (!$cargos): ?><p class="vacio">Ningún cargo coincide con los filtros (eso no prueba que no exista).</p><?php endif; ?>
    <?php foreach ($cargos as $familia => $niveles): ?>
        <h3><?= e($familia) ?></h3>
        <?php foreach ($niveles as $nivel => $lista): ?>
            <h4><?= e($nivel) ?></h4>
            <?php foreach ($lista as $k): $cc = $claims_cargo[$k['id']] ?? []; ?>
                <article class="tarjeta">
                    <header>
                        <span class="codigo"><?= e($k['codigo']) ?></span>
                        <?= etiqueta_simulado((bool) $k['es_simulado']) ?>
                        <a href="detalle.php?tipo=cargo&id=<?= (int) $k['id'] ?>"><b><?= e($k['titulo_original']) ?></b></a>
                        <?php if ($k['titulo_es']): ?><small>(<?= e($k['idioma']) ?> · traducción: <?= e($k['titulo_es']) ?>)</small><?php endif; ?>
                        <?= insignia_consolidada($cc) ?>
                    </header>
                    <p>
                        Titular: <?= $k['titulares'] ? e($k['titulares']) : '<span class="sin-dato">Sin titular</span>' ?>
                        <?php if ($k['anteriores']): ?> · anteriores: <?= e($k['anteriores']) ?><?php endif; ?>
                        · Autoridad de compra: <?= e($k['autoridad_compra']) ?>
                        <?php if ($k['nivel'] === 'Gerencia' && $k['autoridad_compra'] === 'pendiente'): ?>
                            <span class="advertencia">No se supone autoridad de compra por jerarquía.</span>
                        <?php endif; ?>
                    </p>
                    <?php lista_claims($cc); ?>
                </article>
            <?php endforeach; ?>
        <?php endforeach; ?>
    <?php endforeach; ?>
</section>

<section class="bloque">
    <h2>Personas</h2>
    <?php if (!$personas): ?><p class="vacio">Ninguna persona coincide con los filtros.</p><?php endif; ?>
    <?php foreach ($personas as $p): ?>
        <article class="tarjeta">
            <header>
                <span class="codigo"><?= e($p['codigo_demo']) ?></span>
                <?= etiqueta_simulado((bool) $p['es_simulada']) ?>
                <a href="detalle.php?tipo=persona&id=<?= (int) $p['id'] ?>"><b><?= e($p['nombre_display']) ?></b></a>
                <?= insignia_consolidada($claims_persona[$p['id']] ?? []) ?>
            </header>
            <p>Cargo: <?= $p['cargos'] ? e($p['cargos']) : '<span class="sin-dato">Sin cargo conocido</span>' ?></p>
            <?php lista_claims($claims_persona[$p['id']] ?? []); ?>
        </article>
    <?php endforeach; ?>
</section>
<?php pie(); ?>
