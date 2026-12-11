<?php
// P3 · Detalle con evidencia: afirmaciones de un cargo, una persona o la
// organización, atributo por atributo. Muestra la fuente con su enlace,
// la fecha del dato y la fecha de consulta (INV-4), el título original y la
// traducción por separado (INV-2) y el historial de versiones (INV-6).

require_once __DIR__ . '/../lib/vista.php';
require_once __DIR__ . '/../lib/claim-service.php';

$pdo  = obtener_conexion();
$tipo = in_array($_GET['tipo'] ?? '', ['cargo', 'persona', 'organizacion'], true) ? $_GET['tipo'] : 'cargo';
$id   = (int) ($_GET['id'] ?? 0);

if ($tipo === 'cargo') {
    $st = $pdo->prepare('SELECT k.*, f.codigo AS fuente_codigo, f.titulo AS fuente_titulo, f.url AS fuente_url
                           FROM cargo k JOIN fuente f ON f.id = k.id_fuente_titulo WHERE k.id = ?');
    $columna = 'id_cargo';
} elseif ($tipo === 'persona') {
    $st = $pdo->prepare('SELECT * FROM persona WHERE id = ?');
    $columna = 'id_persona';
} else {
    $st = $pdo->prepare('SELECT * FROM organizacion WHERE id = ?');
    $columna = null;
}
$st->execute([$id]);
$entidad = $st->fetch();
if (!$entidad) {
    http_response_code(404);
    encabezado('P3 · Detalle', '');
    echo '<p class="aviso error">No se encontró el registro.</p>';
    pie();
    exit;
}

// Códigos de las afirmaciones de esta entidad (cada código = una afirmación con sus versiones)
if ($columna) {
    // $columna sale de una lista cerrada (id_cargo / id_persona), nunca del usuario.
    $st = $pdo->prepare("SELECT DISTINCT codigo_claim, atributo FROM claim WHERE {$columna} = ? ORDER BY atributo, codigo_claim");
    $st->execute([$id]);
} else {
    $st = $pdo->prepare('SELECT DISTINCT codigo_claim, atributo FROM claim
                          WHERE id_organizacion = ? AND id_cargo IS NULL AND id_persona IS NULL ORDER BY atributo, codigo_claim');
    $st->execute([$id]);
}
$por_atributo = [];
foreach ($st->fetchAll() as $fila) {
    $por_atributo[$fila['atributo']][] = $fila['codigo_claim'];
}

$titulos = ['cargo' => 'Cargo', 'persona' => 'Persona', 'organizacion' => 'Organización'];
encabezado('P3 · Detalle con evidencia · ' . $titulos[$tipo], '',
    'Revisa cada afirmación con su fuente, sus fechas y su historial de versiones.');
?>
<?php if (isset($_GET['ok'])): ?><div class="aviso ok">Afirmación guardada.</div><?php endif; ?>
<section class="bloque ficha">
<?php if ($tipo === 'cargo'): ?>
    <p><span class="codigo"><?= e($entidad['codigo']) ?></span> <?= etiqueta_simulado((bool) $entidad['es_simulado']) ?></p>
    <table class="tabla datos">
        <tr><th>Título original (tal como aparece en la fuente)</th><td class="titulo-original"><?= e($entidad['titulo_original']) ?></td></tr>
        <tr><th>Idioma del título</th><td><?= e($entidad['idioma']) ?></td></tr>
        <tr><th>Traducción al español</th><td><?= $entidad['titulo_es'] !== null ? e($entidad['titulo_es']) : '<span class="sin-dato">No aplica (título en español)</span>' ?></td></tr>
        <tr><th>Familia · nivel</th><td><?= e($entidad['familia']) ?> · <?= e($entidad['nivel']) ?></td></tr>
        <tr><th>Autoridad de compra</th><td><?= e($entidad['autoridad_compra']) ?>
            <?php if ($entidad['nivel'] === 'Gerencia' && $entidad['autoridad_compra'] === 'pendiente'): ?>
                <span class="advertencia">Pendiente: ningún claim la respalda; no se supone por jerarquía.</span><?php endif; ?></td></tr>
        <tr><th>Fuente del título</th><td><?= e($entidad['fuente_codigo']) ?> · <?= e($entidad['fuente_titulo']) ?></td></tr>
    </table>
    <?php
    $st = $pdo->prepare('SELECT p.codigo_demo, p.nombre_display, v.es_vigente, v.fecha_inicio, v.fecha_fin
                           FROM vinculo v JOIN persona p ON p.id = v.id_persona WHERE v.id_cargo = ?');
    $st->execute([$id]);
    $vinculos = $st->fetchAll();
    ?>
    <p>Titulares (tabla vínculo):
        <?php if (!$vinculos): ?><span class="sin-dato">Sin titular registrado</span><?php endif; ?>
        <?php foreach ($vinculos as $v): ?>
            <?= e($v['codigo_demo'] . ' · ' . $v['nombre_display']) ?> (<?= $v['es_vigente'] ? 'vigente' : 'anterior, hasta ' . e($v['fecha_fin']) ?>);
        <?php endforeach; ?>
    </p>
<?php elseif ($tipo === 'persona'): ?>
    <p><span class="codigo"><?= e($entidad['codigo_demo']) ?></span> <?= etiqueta_simulado((bool) $entidad['es_simulada']) ?>
       <b><?= e($entidad['nombre_display']) ?></b></p>
    <?php
    $st = $pdo->prepare('SELECT k.titulo_original, k.codigo, v.es_vigente FROM vinculo v
                           LEFT JOIN cargo k ON k.id = v.id_cargo WHERE v.id_persona = ?');
    $st->execute([$id]);
    ?>
    <p>Vínculos:
        <?php foreach ($st->fetchAll() as $v): ?>
            <?= $v['codigo'] ? e($v['codigo'] . ' · ' . $v['titulo_original']) . ($v['es_vigente'] ? '' : ' (anterior)') : '<span class="sin-dato">Sin cargo conocido</span>' ?>;
        <?php endforeach; ?>
    </p>
<?php else: ?>
    <p><?= etiqueta_simulado(false) ?></p>
    <table class="tabla datos">
        <tr><th>Razón social</th><td><?= e($entidad['razon_social']) ?></td></tr>
        <tr><th>Nombre comercial</th><td><?= e($entidad['nombre_comercial']) ?></td></tr>
        <tr><th>Alias en español</th><td><?= e($entidad['nombre_es']) ?></td></tr>
        <tr><th>Alias en inglés</th><td><?= e($entidad['nombre_en']) ?></td></tr>
        <tr><th>Dominio oficial</th><td><?= e($entidad['dominio_oficial']) ?></td></tr>
    </table>
<?php endif; ?>
</section>

<h2>Afirmaciones, atributo por atributo</h2>
<?php if (!$por_atributo): ?><p class="vacio">Sin afirmaciones registradas (eso no prueba que el dato no exista).</p><?php endif; ?>

<?php foreach ($por_atributo as $atributo => $codigos): ?>
    <section class="bloque">
        <h3>Atributo: <?= e($atributo) ?></h3>
        <?php foreach ($codigos as $codigo): $versiones = historial_claim($codigo); ?>
            <table class="tabla versiones">
                <thead><tr><th>Versión</th><th>Valor</th><th>Estado</th><th>Fuente</th><th>Fecha del dato</th><th>Fecha de consulta</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($versiones as $v): ?>
                    <tr class="<?= $v['es_historico'] ? 'historica' : 'activa' ?>">
                        <td><?= e($codigo) ?> · v<?= (int) $v['numero_version'] ?><br>
                            <small><?= $v['es_historico'] ? 'Histórica' : 'Versión vigente' ?></small></td>
                        <td class="<?= $v['estado_evidencia'] === 'Sugerido por PREVERIX' ? 'es-sugerido' : '' ?>">
                            <?php if (($v['idioma'] ?? null) === 'en'): ?>
                                <b>Original (en):</b> <?= e($v['texto']) ?><br><b>Traducción (es):</b> <?= e($v['traduccion_es']) ?>
                            <?php else: ?>
                                <?= e($v['texto']) ?>
                            <?php endif; ?>
                            <?php if (!empty($v['texto_literal'])): ?><br><small>Literal: «<?= e($v['texto_literal']) ?>»</small><?php endif; ?>
                        </td>
                        <td><?= insignia_evidencia($v['estado_evidencia']) ?><br><?= insignia_vigencia($v['estado_vigencia']) ?></td>
                        <td><?= e($v['fuente_codigo']) ?> · <?= e($v['fuente_titulo']) ?><br>
                            <?php if ($v['fuente_url']): ?>
                                <a href="<?= e($v['fuente_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($v['fuente_url']) ?></a>
                            <?php else: ?>
                                <span class="simulado">Simulado</span> <small>sin enlace</small>
                            <?php endif; ?></td>
                        <td><?= $v['fecha_dato'] ? e($v['fecha_dato']) : '<span class="sin-dato">sin fecha</span>' ?></td>
                        <td><?= e($v['fecha_consulta']) ?></td>
                        <td><?php if (!$v['es_historico']): ?><a class="boton" href="afirmacion.php?corregir=<?= (int) $v['id'] ?>">Corregir</a><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>
    </section>
<?php endforeach; ?>

<p class="acciones"><a class="boton" href="afirmacion.php?tipo=<?= e($tipo) ?>&id=<?= $id ?>">Registrar otra afirmación sobre este registro</a>
   <a class="boton secundario" href="directorio.php">Volver al directorio</a></p>
<?php pie(); ?>
