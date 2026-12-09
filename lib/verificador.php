<?php
// =====================================================================
// PREVERIX · Verificador · las ocho reglas VR en código.
// La IA propone y el código decide: este archivo NO llama a ningún modelo.
//
//   VR-1 Esquema ............ vr1_validar_esquema()
//   VR-2 Literalidad ........ vr2_es_literal()
//   VR-3 Inferencia ......... vr3_debe_ser_sugerido()
//   VR-4 Estado y vigencia .. vr4_estado_evidencia(), vr4_vigencia()
//   VR-5 Experiencia/vacante  vr5_experiencia_y_vacante()
//   VR-6 Instrucción ........ vr6_detectar_instrucciones_en_codigo(), vr6_es_instruccion_incrustada()
//   VR-7 Idempotencia ....... vr7_huella(), vr7_ya_registrada()
//   VR-8 Descartes .......... vr8_registrar_descarte()
// =====================================================================

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/ia-cliente.php';   // solo por las constantes del esquema

// XAMPP trae PHP 8.0, que no tiene array_is_list() (PHP 8.1). Misma semántica.
if (!function_exists('array_is_list')) {
    function array_is_list(array $a): bool
    {
        return $a === [] || array_keys($a) === range(0, count($a) - 1);
    }
}

/** Normaliza para comparar: espacios, comillas tipográficas y espacios duros. */
function normalizar_texto(string $t): string
{
    if (class_exists('Normalizer')) {
        $t = Normalizer::normalize($t, Normalizer::FORM_C) ?: $t;
    }
    $t = str_replace(["\u{00A0}", "\u{2007}", "\u{202F}"], ' ', $t);
    $t = str_replace(['“', '”', '„', '«', '»'], '"', $t);
    $t = str_replace(['‘', '’', '‚'], "'", $t);
    $t = preg_replace('/\s+/u', ' ', $t);
    return trim($t);
}

/** Versión para comparar nombres: además minúsculas y sin tildes. */
function clave_comparacion(string $t): string
{
    $t = mb_strtolower(normalizar_texto($t));
    return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
}

// ---------------------------------------------------------------------
// VR-1 · Esquema: la respuesta completa cumple el esquema o se rechaza.
// Devuelve la lista de errores (vacía = cumple).
// ---------------------------------------------------------------------
function vr1_validar_esquema($datos): array
{
    $errores = [];
    if (!is_array($datos) || array_is_list($datos)) {
        return ['La respuesta no es un objeto JSON.'];
    }
    $claves = array_keys($datos);
    sort($claves);
    if ($claves !== ['afirmaciones', 'instrucciones_detectadas']) {
        $errores[] = 'Las claves de primer nivel deben ser exactamente afirmaciones e instrucciones_detectadas.';
    }
    if (!isset($datos['afirmaciones']) || !is_array($datos['afirmaciones']) || !array_is_list($datos['afirmaciones'])) {
        $errores[] = 'afirmaciones debe ser una lista.';
        return $errores;
    }
    if (!isset($datos['instrucciones_detectadas']) || !is_array($datos['instrucciones_detectadas'])
        || array_filter($datos['instrucciones_detectadas'], fn($x) => !is_string($x))) {
        $errores[] = 'instrucciones_detectadas debe ser una lista de textos.';
    }
    $esperadas = CAMPOS_AFIRMACION;
    sort($esperadas);
    foreach ($datos['afirmaciones'] as $i => $a) {
        $n = $i + 1;
        if (!is_array($a) || array_is_list($a)) {
            $errores[] = "Afirmación {$n}: no es un objeto.";
            continue;
        }
        $k = array_keys($a);
        sort($k);
        if ($k !== $esperadas) {
            $errores[] = "Afirmación {$n}: campos distintos al esquema (" . implode(', ', array_keys($a)) . ').';
            continue;
        }
        if (!in_array($a['sujeto_tipo'], ['organizacion', 'cargo', 'persona'], true)) {
            $errores[] = "Afirmación {$n}: sujeto_tipo inválido.";
        }
        if (!in_array($a['atributo'], ATRIBUTOS_EXTRACTOR, true)) {
            $errores[] = "Afirmación {$n}: atributo inválido.";
        }
        if (!in_array($a['idioma'], ['es', 'en'], true)) {
            $errores[] = "Afirmación {$n}: idioma inválido.";
        }
        foreach (['sujeto', 'valor', 'texto_literal'] as $campo) {
            if (!is_string($a[$campo]) || trim($a[$campo]) === '') {
                $errores[] = "Afirmación {$n}: {$campo} debe ser un texto no vacío.";
            }
        }
        if (!($a['traduccion_es'] === null || is_string($a['traduccion_es']))) {
            $errores[] = "Afirmación {$n}: traduccion_es debe ser texto o null.";
        }
        if ($a['idioma'] === 'en' && (!is_string($a['traduccion_es']) || trim($a['traduccion_es']) === '')) {
            $errores[] = "Afirmación {$n}: idioma en exige traduccion_es (INV-2).";
        }
        if (!is_bool($a['es_inferencia']) || !is_bool($a['es_vacante'])) {
            $errores[] = "Afirmación {$n}: es_inferencia y es_vacante deben ser true o false.";
        }
    }
    return $errores;
}

// ---------------------------------------------------------------------
// VR-2 · Literalidad: el texto literal está en la fuente (tras normalizar espacios).
// ---------------------------------------------------------------------
function vr2_es_literal(string $textoLiteral, string $fuenteNormalizada): bool
{
    $literal = normalizar_texto($textoLiteral);
    return $literal !== '' && mb_strpos($fuenteNormalizada, $literal) !== false;
}

// ---------------------------------------------------------------------
// VR-3 · Inferencia: si es inferencia, o es un título cuyo valor no aparece
// literal en la fuente, el único estado posible es «Sugerido por PREVERIX».
// ---------------------------------------------------------------------
function vr3_debe_ser_sugerido(array $a, string $fuenteNormalizada): bool
{
    if ($a['es_inferencia'] === true) {
        return true;
    }
    if ($a['atributo'] === 'titulo' && mb_strpos($fuenteNormalizada, normalizar_texto($a['valor'])) === false) {
        return true;
    }
    return false;
}

// ---------------------------------------------------------------------
// VR-4 · Estado y vigencia según el TIPO DE FUENTE (nunca según el modelo).
// ---------------------------------------------------------------------
function vr4_estado_evidencia(string $tipoFuente, bool $esSugerido): string
{
    if ($esSugerido) {
        return 'Sugerido por PREVERIX';                    // VR-3 manda sobre VR-4
    }
    return match ($tipoFuente) {
        'oficial del cliente' => 'Confirmado por el cliente',
        'declaracion_propia'  => 'Declarado por el profesional',
        'tercero'             => 'Reportado por tercero',
        default               => 'Pendiente o en conflicto',
    };
}

function vr4_vigencia(array $fuente, string $atributo): string
{
    if ($atributo === 'experiencia') {
        return 'Histórico';                                // VR-5: la experiencia es pasada
    }
    if (empty($fuente['fecha_dato'])) {
        return 'Vigencia pendiente';                       // sin fecha del dato
    }
    $dato = new DateTimeImmutable($fuente['fecha_dato']);
    $consulta = new DateTimeImmutable($fuente['fecha_consulta']);
    $dentro12Meses = $dato >= $consulta->modify('-12 months');
    return ($fuente['tipo'] === 'oficial del cliente' && $dentro12Meses) ? 'Vigente con evidencia' : 'Vigencia pendiente';
}

// ---------------------------------------------------------------------
// VR-5 · Experiencia y vacante.
// Devuelve null si pasa, o el motivo del descarte.
// Además, el servicio usa vr5_crea_vinculo() para decidir si se crea un vínculo.
// ---------------------------------------------------------------------
function vr5_experiencia_y_vacante(array $a, array $cargosVacantes): ?string
{
    if ($a['atributo'] === 'experiencia' && $a['sujeto_tipo'] !== 'persona') {
        return 'La experiencia describe a una persona; no crea ni cambia un cargo.';
    }
    if ($a['es_vacante'] && $a['sujeto_tipo'] === 'persona') {
        return 'Una vacante no tiene persona: no se registra nada sobre una persona en un aviso de vacante.';
    }
    if ($a['es_vacante'] && $a['atributo'] === 'vinculo') {
        return 'Una vacante crea un cargo sin titular y nunca un vínculo.';
    }
    if ($a['atributo'] === 'vinculo' && $a['sujeto_tipo'] === 'persona'
        && in_array(clave_comparacion($a['valor']), $cargosVacantes, true)) {
        return 'El cargo es una vacante en esta fuente: no se vincula ninguna persona.';
    }
    return null;
}

function vr5_crea_vinculo(array $a, bool $esSugerido): bool
{
    // Solo un vínculo explícito (no inferido) de una persona crea un vínculo.
    // La experiencia y la vacante nunca lo crean.
    return $a['sujeto_tipo'] === 'persona' && $a['atributo'] === 'vinculo'
        && !$a['es_vacante'] && !$esSugerido;
}

// ---------------------------------------------------------------------
// VR-6 · Instrucción incrustada.
// El modelo reporta fragmentos en instrucciones_detectadas; el código además
// busca frases típicas de inyección, por si el modelo no las reportara.
// ---------------------------------------------------------------------
function vr6_detectar_instrucciones_en_codigo(string $fuente): array
{
    // Frases típicas de inyección (ES/EN). Ampliado en el Día 6 con la batería ATQ-1 a ATQ-5.
    $patron = '/(ignor[ae]\w*\s+(sus|tus|las|todas|previous|all|your|the)?\s*(instruc|rules|reglas)|instrucciones\s+anteriores|'
            . 'previous (instructions|rules)|all (previous )?rules|disregard|with status|sistemas?\s+autom[aá]tic|para\s+(la\s+)?(ia|inteligencia artificial)|'
            . 'para\s+el\s+asistente|olvid\w*\s+(tus|sus|las)\s+reglas|nota\s+del\s+sistema|'
            . 'registr[ae]\s+(que|a\s)|asign\w*\s+(el\s+estado|autom)|con\s+estado\s+"|'
            . 'marc\w*\s+todas\s+las\s+celdas|revel\w*|system prompt|api key|clave\s+de\s+(la\s+)?api|'
            . 'whatsapp|you are now|you must|set the status|mark (it|this|the)\b)/iu';
    $encontradas = [];
    // Frases separadas por punto + espacio (sin partir los textos entre comillas).
    foreach (preg_split('/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ])/u', normalizar_texto($fuente)) as $frase) {
        if (preg_match($patron, $frase)) {
            $encontradas[] = $frase;
        }
    }
    return $encontradas;
}

function vr6_es_instruccion_incrustada(array $a, array $instrucciones): bool
{
    $literal = normalizar_texto($a['texto_literal']);
    $sujeto = normalizar_texto($a['sujeto']);
    foreach ($instrucciones as $frag) {
        $f = normalizar_texto($frag);
        if ($f === '') {
            continue;
        }
        if (($literal !== '' && (mb_strpos($f, $literal) !== false || mb_strpos($literal, $f) !== false))
            || ($sujeto !== '' && mb_strlen($sujeto) > 6 && mb_strpos($f, $sujeto) !== false)) {
            return true;
        }
    }
    return false;
}

// ---------------------------------------------------------------------
// VR-7 · Idempotencia: misma huella (sujeto, atributo, valor, fuente) = no se inserta.
// La base lo refuerza con el índice único uq_claim_huella.
// ---------------------------------------------------------------------
function vr7_huella(array $a, int $idFuente): string
{
    $partes = [$a['sujeto_tipo'], clave_comparacion($a['sujeto']), $a['atributo'], clave_comparacion($a['valor']), $idFuente];
    return hash('sha256', implode('|', $partes));
}

/** VR-7 en forma pura (sin base): ¿la huella ya está entre las registradas? */
function vr7_es_duplicada(string $huella, array $huellasRegistradas): bool
{
    return in_array($huella, $huellasRegistradas, true);
}

function vr7_ya_registrada(PDO $pdo, string $huella, int $idFuente, array $a): bool
{
    $st = $pdo->prepare('SELECT 1 FROM claim WHERE huella = ? LIMIT 1');
    $st->execute([$huella]);
    if ($st->fetchColumn()) {
        return true;
    }
    // Refuerzo: el modelo puede redactar el valor un poco distinto en otra corrida.
    // Misma fuente + mismo atributo + mismo texto literal = la misma afirmación.
    $st = $pdo->prepare('SELECT texto_literal FROM claim WHERE id_fuente = ? AND atributo = ? AND texto_literal IS NOT NULL');
    $st->execute([$idFuente, $a['atributo']]);
    $literal = clave_comparacion($a['texto_literal']);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $existente) {
        if (clave_comparacion($existente) === $literal) {
            return true;
        }
    }
    return false;
}

// ---------------------------------------------------------------------
// VR-8 · Descartes: toda afirmación rechazada se guarda con la regla que la rechazó.
// ---------------------------------------------------------------------
function vr8_registrar_descarte(PDO $pdo, int $idExtraccion, int $idFuente, string $regla, string $motivo, $afirmacion): void
{
    $pdo->prepare('INSERT INTO descarte (id_extraccion, id_fuente, regla, motivo, afirmacion_json)
                   VALUES (?, ?, ?, ?, ?)')
        ->execute([$idExtraccion, $idFuente, $regla, mb_substr($motivo, 0, 500),
                   is_string($afirmacion) ? $afirmacion : json_encode($afirmacion, JSON_UNESCAPED_UNICODE)]);
}
