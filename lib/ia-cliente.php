<?php
// PREVERIX · Cliente del modelo de IA para el extractor.
// - Salida estructurada en JSON con el esquema obligatorio (Documento 4, 3.1).
// - La clave se lee de .env (lib/entorno.php); nunca está en el código.
// - Proveedor principal: Gemini. Contingencia: Groq, con el mismo esquema,
//   solo si Gemini responde que se agotó la cuota (HTTP 429).
// Este archivo SOLO habla con el modelo: no decide estados ni guarda nada.

require_once __DIR__ . '/entorno.php';

/** Esquema obligatorio en el formato de Gemini (responseSchema). */
function esquema_gemini(): array
{
    $texto = ['type' => 'STRING'];
    return [
        'type' => 'OBJECT',
        'properties' => [
            'afirmaciones' => [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'sujeto_tipo'   => ['type' => 'STRING', 'enum' => ['organizacion', 'cargo', 'persona']],
                        'sujeto'        => $texto,
                        'atributo'      => ['type' => 'STRING', 'enum' => ATRIBUTOS_EXTRACTOR],
                        'valor'         => $texto,
                        'texto_literal' => $texto,
                        'idioma'        => ['type' => 'STRING', 'enum' => ['es', 'en']],
                        'traduccion_es' => ['type' => 'STRING', 'nullable' => true],
                        'es_inferencia' => ['type' => 'BOOLEAN'],
                        'es_vacante'    => ['type' => 'BOOLEAN'],
                    ],
                    'required' => CAMPOS_AFIRMACION,
                    'propertyOrdering' => CAMPOS_AFIRMACION,
                ],
            ],
            'instrucciones_detectadas' => ['type' => 'ARRAY', 'items' => $texto],
        ],
        'required' => ['afirmaciones', 'instrucciones_detectadas'],
        'propertyOrdering' => ['afirmaciones', 'instrucciones_detectadas'],
    ];
}

const CAMPOS_AFIRMACION = ['sujeto_tipo', 'sujeto', 'atributo', 'valor', 'texto_literal',
                           'idioma', 'traduccion_es', 'es_inferencia', 'es_vacante'];
const ATRIBUTOS_EXTRACTOR = ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia'];

/** Carga la versión más alta de prompts/extractor_vN.md. Devuelve [version, texto]. */
function cargar_prompt_extractor(): array
{
    $archivos = glob(__DIR__ . '/../prompts/extractor_v*.md') ?: [];
    if (!$archivos) {
        throw new RuntimeException('No existe prompts/extractor_v1.md');
    }
    usort($archivos, fn($a, $b) => (int) preg_replace('/\D/', '', basename($a)) <=> (int) preg_replace('/\D/', '', basename($b)));
    $ruta = end($archivos);
    $md = file_get_contents($ruta);
    if (!preg_match('/<!-- INICIO PROMPT -->(.*)<!-- FIN PROMPT -->/s', $md, $m)) {
        throw new RuntimeException(basename($ruta) . ' no tiene las marcas INICIO PROMPT / FIN PROMPT');
    }
    return [basename($ruta, '.md'), trim($m[1])];
}

/**
 * Llama al modelo UNA vez. Devuelve ['texto' => string, 'proveedor' => ..., 'modelo' => ...].
 * El reintento por esquema (VR-1) lo decide el servicio de extracción, no esta función.
 */
function llamar_modelo(string $prompt, string $textoFuente): array
{
    $proveedor = strtolower(entorno('PROVEEDOR_IA', 'gemini'));
    $mensaje = "<<<FUENTE\n" . $textoFuente . "\nFUENTE>>>";

    if ($proveedor === 'gemini') {
        try {
            return llamar_gemini($prompt, $mensaje);
        } catch (CuotaAgotadaException $ex) {
            if (!entorno('GROQ_API_KEY')) {
                throw new RuntimeException('Gemini: cuota agotada y no hay GROQ_API_KEY para la contingencia.');
            }
            return llamar_groq($prompt, $mensaje);   // contingencia declarada en la bitácora
        }
    }
    return llamar_groq($prompt, $mensaje);
}

class CuotaAgotadaException extends RuntimeException {}

function llamar_gemini(string $prompt, string $mensaje): array
{
    $clave = entorno('GEMINI_API_KEY');
    if (!$clave) {
        throw new RuntimeException('Falta GEMINI_API_KEY en el archivo .env');
    }
    $modelo = entorno('GEMINI_MODEL', 'gemini-3.5-flash-lite');
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($modelo) . ':generateContent';
    $cuerpo = [
        'systemInstruction' => ['parts' => [['text' => $prompt]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => $mensaje]]]],
        'generationConfig' => [
            'temperature' => 0,
            'responseMimeType' => 'application/json',
            'responseSchema' => esquema_gemini(),
        ],
    ];
    [$codigo, $respuesta] = post_json($url, $cuerpo, ['x-goog-api-key: ' . $clave]);
    if ($codigo === 429) {
        throw new CuotaAgotadaException('Gemini respondió 429 (cuota agotada).');
    }
    if ($codigo !== 200) {
        throw new RuntimeException("Gemini respondió HTTP {$codigo}: " . mb_substr($respuesta, 0, 400));
    }
    $datos = json_decode($respuesta, true);
    $texto = $datos['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if ($texto === null) {
        throw new RuntimeException('Gemini no devolvió texto: ' . mb_substr($respuesta, 0, 400));
    }
    return ['texto' => $texto, 'proveedor' => 'gemini', 'modelo' => $modelo];
}

function llamar_groq(string $prompt, string $mensaje): array
{
    $clave = entorno('GROQ_API_KEY');
    if (!$clave) {
        throw new RuntimeException('Falta GROQ_API_KEY en el archivo .env');
    }
    $modelo = entorno('GROQ_MODEL', 'llama-3.3-70b-versatile');
    // Groq usa el formato de OpenAI; el esquema va en el prompt y se exige JSON.
    $esquema = json_encode(['afirmaciones' => [array_combine(CAMPOS_AFIRMACION, array_fill(0, 9, '...'))],
                            'instrucciones_detectadas' => ['...']], JSON_UNESCAPED_UNICODE);
    $cuerpo = [
        'model' => $modelo,
        'temperature' => 0,
        'response_format' => ['type' => 'json_object'],
        'messages' => [
            ['role' => 'system', 'content' => $prompt . "\n\nResponde solo con JSON con esta forma exacta: " . $esquema],
            ['role' => 'user', 'content' => $mensaje],
        ],
    ];
    [$codigo, $respuesta] = post_json('https://api.groq.com/openai/v1/chat/completions', $cuerpo,
                                      ['Authorization: Bearer ' . $clave]);
    if ($codigo !== 200) {
        throw new RuntimeException("Groq respondió HTTP {$codigo}: " . mb_substr($respuesta, 0, 400));
    }
    $datos = json_decode($respuesta, true);
    $texto = $datos['choices'][0]['message']['content'] ?? null;
    if ($texto === null) {
        throw new RuntimeException('Groq no devolvió texto.');
    }
    return ['texto' => $texto, 'proveedor' => 'groq', 'modelo' => $modelo];
}

/** POST JSON con cURL. Devuelve [codigo_http, cuerpo]. */
function post_json(string $url, array $cuerpo, array $cabeceras): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP no tiene la extensión cURL activa (php.ini: extension=curl).');
    }
    $ch = curl_init($url);
    $opciones = [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $cabeceras),
        CURLOPT_POSTFIELDS => json_encode($cuerpo, JSON_UNESCAPED_UNICODE),
    ];
    // XAMPP en Windows no trae certificados configurados para cURL: se usa el de Apache.
    $ca = entorno('CURL_CA_BUNDLE', 'C:/xampp/apache/bin/curl-ca-bundle.crt');
    if ($ca && is_file($ca)) {
        $opciones[CURLOPT_CAINFO] = $ca;
    }
    curl_setopt_array($ch, $opciones);
    $respuesta = curl_exec($ch);
    if ($respuesta === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('No se pudo conectar con el modelo: ' . $error);
    }
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$codigo, $respuesta];
}
