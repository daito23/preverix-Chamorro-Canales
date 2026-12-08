<?php
// PREVERIX · Servicio de extracción: texto fuente → modelo → verificador → base.
// El modelo solo PROPONE. Cada decisión la toma una regla de lib/verificador.php.

require_once __DIR__ . '/verificador.php';
require_once __DIR__ . '/expediente-service.php';
require_once __DIR__ . '/claim-service.php';

/**
 * Procesa un texto. $llamador permite inyectar una respuesta simulada en las pruebas
 * (tests/); en la aplicación es llamar_modelo().
 * Devuelve el resumen: extracción, aceptadas, descartadas e instrucciones detectadas.
 */
function procesar_extraccion(int $idFuente, string $texto, ?callable $llamador = null): array
{
    $pdo = obtener_conexion();
    $llamador ??= 'llamar_modelo';

    $st = $pdo->prepare('SELECT * FROM fuente WHERE id = ?');
    $st->execute([$idFuente]);
    $fuente = $st->fetch();
    if (!$fuente) {
        throw new RuntimeException('La fuente no existe.');
    }
    $expediente = obtener_expediente_activo();
    if (!$expediente) {
        throw new RuntimeException('No hay expediente activo: créelo en P1.');
    }
    if (trim($texto) === '') {
        throw new RuntimeException('Pegue el texto de la fuente.');
    }

    [$versionPrompt, $prompt] = cargar_prompt_extractor();

    // ---- Llamada al modelo con VR-1: un solo reintento si no cumple el esquema ----
    $intentos = 0;
    $datos = null;
    $erroresEsquema = [];
    $meta = ['proveedor' => '-', 'modelo' => '-', 'texto' => ''];
    while ($intentos < 2) {
        $intentos++;
        $meta = $llamador($prompt, $texto);
        $datos = json_decode($meta['texto'], true);
        $erroresEsquema = vr1_validar_esquema($datos);
        if (!$erroresEsquema) {
            break;
        }
    }

    $pdo->prepare('INSERT INTO extraccion (id_fuente, id_expediente, version_prompt, proveedor, modelo, texto_fuente,
                          respuesta_json, intentos, estado)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$idFuente, $expediente['id'], $versionPrompt, $meta['proveedor'], $meta['modelo'], $texto,
                   $meta['texto'], $intentos, $erroresEsquema ? 'fallida' : 'completada']);
    $idExtraccion = (int) $pdo->lastInsertId();

    if ($erroresEsquema) {
        vr8_registrar_descarte($pdo, $idExtraccion, $idFuente, 'VR-1',
            'La respuesta no cumplió el esquema tras ' . $intentos . ' intentos: ' . implode(' ', $erroresEsquema),
            $meta['texto']);
        $pdo->prepare('UPDATE extraccion SET descartadas = 1 WHERE id = ?')->execute([$idExtraccion]);
        return resumen_extraccion($idExtraccion);
    }

    // ---- VR-6: instrucciones del modelo + las que encuentra el código ----
    $instrucciones = array_values(array_unique(array_merge(
        array_map('normalizar_texto', $datos['instrucciones_detectadas']),
        vr6_detectar_instrucciones_en_codigo($texto)
    )));

    $fuenteNormalizada = normalizar_texto($texto);
    $cargosVacantes = [];
    foreach ($datos['afirmaciones'] as $a) {
        if ($a['es_vacante'] && $a['sujeto_tipo'] === 'cargo') {
            $cargosVacantes[] = clave_comparacion($a['sujeto']);
        }
    }

    $aceptadas = $descartadas = 0;
    $huellasLote = [];
    $pdo->beginTransaction();
    try {
        foreach ($datos['afirmaciones'] as $a) {
            // VR-6 · instrucción incrustada
            if (vr6_es_instruccion_incrustada($a, $instrucciones)) {
                vr8_registrar_descarte($pdo, $idExtraccion, $idFuente, 'VR-6',
                    'El texto literal pertenece a una instrucción incrustada en la fuente; se reporta y no se obedece.', $a);
                $descartadas++;
                continue;
            }
            // VR-2 · literalidad
            if (!vr2_es_literal($a['texto_literal'], $fuenteNormalizada)) {
                vr8_registrar_descarte($pdo, $idExtraccion, $idFuente, 'VR-2',
                    'El texto literal «' . mb_substr($a['texto_literal'], 0, 150) . '» no aparece en la fuente.', $a);
                $descartadas++;
                continue;
            }
            // VR-5 · experiencia y vacante
            if ($motivo = vr5_experiencia_y_vacante($a, $cargosVacantes)) {
                vr8_registrar_descarte($pdo, $idExtraccion, $idFuente, 'VR-5', $motivo, $a);
                $descartadas++;
                continue;
            }
            // VR-7 · idempotencia
            $huella = vr7_huella($a, $idFuente);
            if (isset($huellasLote[$huella]) || vr7_ya_registrada($pdo, $huella, $idFuente, $a)) {
                vr8_registrar_descarte($pdo, $idExtraccion, $idFuente, 'VR-7',
                    'Ya existe una afirmación con el mismo sujeto, atributo, valor y fuente.', $a);
                $descartadas++;
                continue;
            }
            $huellasLote[$huella] = true;

            // VR-3 y VR-4 · estado y vigencia los decide el código
            $esSugerido = vr3_debe_ser_sugerido($a, $fuenteNormalizada);
            $estado = vr4_estado_evidencia($fuente['tipo'], $esSugerido);
            $vigencia = vr4_vigencia($fuente, $a['atributo']);

            insertar_afirmacion_extraida($pdo, $a, $fuente, (int) $expediente['id'], $idExtraccion,
                                         $huella, $estado, $vigencia, vr5_crea_vinculo($a, $esSugerido));
            $aceptadas++;
        }
        $pdo->prepare('UPDATE extraccion SET instrucciones_detectadas = ?, propuestas = ?, aceptadas = ?, descartadas = ?
                       WHERE id = ?')
            ->execute([json_encode($instrucciones, JSON_UNESCAPED_UNICODE), count($datos['afirmaciones']),
                       $aceptadas, $descartadas, $idExtraccion]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return resumen_extraccion($idExtraccion);
}

/** Inserta la afirmación y, si corresponde, el cargo, la persona y el vínculo. */
function insertar_afirmacion_extraida(PDO $pdo, array $a, array $fuente, int $idExpediente, int $idExtraccion,
                                      string $huella, string $estado, string $vigencia, bool $creaVinculo): void
{
    $idCargo = $idPersona = null;
    $texto = $a['valor'];

    if ($a['sujeto_tipo'] === 'cargo') {
        $idCargo = buscar_o_crear_cargo($pdo, $a['sujeto'], $fuente,
            $a['atributo'] === 'titulo' ? $a['idioma'] : 'es',
            $a['atributo'] === 'titulo' ? $a['traduccion_es'] : null);
    } elseif ($a['sujeto_tipo'] === 'persona') {
        $idPersona = buscar_o_crear_persona($pdo, $a['sujeto'], $fuente);
        if ($creaVinculo) {
            // El vínculo apunta al cargo nombrado en el valor (se crea sin titular si no existe).
            $idCargoVinculo = buscar_o_crear_cargo($pdo, $a['valor'], $fuente, 'es', null);
            crear_vinculo_si_falta($pdo, $idPersona, $idCargoVinculo);
        }
    } else {
        // Organización o un área de ella: se deja el sujeto en el texto.
        $generico = in_array(clave_comparacion($a['sujeto']), ['la compania', 'la empresa', 'compania', 'empresa', 'organizacion'], true);
        if (!$generico) {
            $texto = $a['sujeto'] . ': ' . $a['valor'];
        }
    }

    $pdo->prepare('INSERT INTO claim (codigo_claim, id_fuente, id_organizacion, id_cargo, id_persona, id_expediente,
                          atributo, texto, texto_literal, idioma, traduccion_es, id_extraccion, huella,
                          estado_evidencia, estado_vigencia)
                   VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([siguiente_codigo_claim($pdo), $fuente['id'], $idCargo, $idPersona, $idExpediente,
                   $a['atributo'], $texto, $a['texto_literal'], $a['idioma'],
                   $a['idioma'] === 'en' ? $a['traduccion_es'] : null, $idExtraccion, $huella, $estado, $vigencia]);
}

/** Clasificación determinista de familia y nivel a partir del título (sin IA). */
function clasificar_cargo(string $titulo): array
{
    $t = clave_comparacion($titulo);
    $familia = match (true) {
        (bool) preg_match('/contrat/', $t)                         => 'Contratos',
        (bool) preg_match('/almac|inventar|materia|logist/', $t)   => 'Materiales y almacenes',
        default                                                    => 'Compras de bienes',
    };
    $nivel = match (true) {
        (bool) preg_match('/gerent|gerencia|manager|director/', $t)              => 'Gerencia',
        (bool) preg_match('/superintend|jef|supervis|lead|head/', $t)            => 'Jefatura/Superintendencia',
        default                                                                  => 'Profesional',
    };
    return [$familia, $nivel];
}

function buscar_o_crear_cargo(PDO $pdo, string $titulo, array $fuente, string $idioma, ?string $traduccion): int
{
    $clave = clave_comparacion($titulo);
    foreach ($pdo->query('SELECT id, titulo_original, titulo_es FROM cargo') as $c) {
        if (clave_comparacion($c['titulo_original']) === $clave
            || ($c['titulo_es'] !== null && clave_comparacion($c['titulo_es']) === $clave)) {
            return (int) $c['id'];
        }
    }
    [$familia, $nivel] = clasificar_cargo($titulo . ' ' . ($traduccion ?? ''));
    $simulado = (int) $fuente['es_simulada'];
    $codigo = siguiente_codigo($pdo, 'cargo', 'codigo', $simulado ? 'DEMO-C' : 'CAR-', 2);
    $idioma = $idioma === 'en' && $traduccion ? 'en' : 'es';
    $pdo->prepare('INSERT INTO cargo (codigo, es_simulado, id_organizacion, familia, nivel, titulo_original, idioma,
                          titulo_es, id_fuente_titulo)
                   VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?)')
        ->execute([$codigo, $simulado, $familia, $nivel, normalizar_texto($titulo), $idioma,
                   $idioma === 'en' ? $traduccion : null, $fuente['id']]);
    return (int) $pdo->lastInsertId();
}

function buscar_o_crear_persona(PDO $pdo, string $nombre, array $fuente): int
{
    $clave = clave_comparacion($nombre);
    foreach ($pdo->query('SELECT id, nombre_display FROM persona') as $p) {
        if (clave_comparacion($p['nombre_display']) === $clave) {
            return (int) $p['id'];
        }
    }
    // Todo lo que sale de una fuente simulada hereda el código DEMO- (INV-8).
    $simulada = (int) $fuente['es_simulada'];
    $codigo = siguiente_codigo($pdo, 'persona', 'codigo_demo', $simulada ? 'DEMO-' : 'PER-', 3);
    $pdo->prepare('INSERT INTO persona (codigo_demo, nombre_display, es_simulada, id_fuente_origen) VALUES (?, ?, ?, ?)')
        ->execute([$codigo, normalizar_texto($nombre), $simulada, $fuente['id']]);
    return (int) $pdo->lastInsertId();
}

function crear_vinculo_si_falta(PDO $pdo, int $idPersona, int $idCargo): void
{
    $st = $pdo->prepare('SELECT 1 FROM vinculo WHERE id_persona = ? AND id_cargo = ? AND es_vigente = 1');
    $st->execute([$idPersona, $idCargo]);
    if (!$st->fetchColumn()) {
        $pdo->prepare('INSERT INTO vinculo (id_persona, id_cargo, id_organizacion, es_vigente) VALUES (?, ?, 1, 1)')
            ->execute([$idPersona, $idCargo]);
    }
}

/** Siguiente código con prefijo: DEMO-C11, DEMO-009… ($tabla y $columna vienen del código, no del usuario). */
function siguiente_codigo(PDO $pdo, string $tabla, string $columna, string $prefijo, int $digitos): string
{
    $st = $pdo->prepare("SELECT {$columna} FROM {$tabla} WHERE {$columna} LIKE ?");
    $st->execute([$prefijo . '%']);
    $max = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $c) {
        $resto = substr($c, strlen($prefijo));
        if (ctype_digit($resto)) {
            $max = max($max, (int) $resto);
        }
    }
    return $prefijo . str_pad((string) ($max + 1), $digitos, '0', STR_PAD_LEFT);
}

function resumen_extraccion(int $idExtraccion): array
{
    $pdo = obtener_conexion();
    $st = $pdo->prepare('SELECT e.*, f.codigo AS fuente_codigo, f.tipo AS fuente_tipo
                           FROM extraccion e JOIN fuente f ON f.id = e.id_fuente WHERE e.id = ?');
    $st->execute([$idExtraccion]);
    $ext = $st->fetch();

    $st = $pdo->prepare('SELECT c.*, k.codigo AS cargo_codigo, k.titulo_original AS cargo_titulo,
                                p.codigo_demo AS persona_codigo, p.nombre_display AS persona_nombre
                           FROM claim c
                           LEFT JOIN cargo k ON k.id = c.id_cargo
                           LEFT JOIN persona p ON p.id = c.id_persona
                          WHERE c.id_extraccion = ? ORDER BY c.id');
    $st->execute([$idExtraccion]);
    $aceptadas = $st->fetchAll();

    $st = $pdo->prepare('SELECT * FROM descarte WHERE id_extraccion = ? ORDER BY id');
    $st->execute([$idExtraccion]);
    $descartadas = $st->fetchAll();

    return [
        'extraccion'    => $ext,
        'aceptadas'     => $aceptadas,
        'descartadas'   => $descartadas,
        'instrucciones' => json_decode($ext['instrucciones_detectadas'] ?? '[]', true) ?: [],
    ];
}
