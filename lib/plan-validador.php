<?php
// =====================================================================
// PREVERIX · Validación del plan R01 en código (Día 5). Sin IA.
// El agente PROPONE el JSON; esta función decide si se puede mostrar y aceptar.
// Rechaza el plan completo si:
//   - no cumple la estructura obligatoria (claves exactas, 5 a 8 pasos);
//   - un paso no tiene citas, o cita un código que no existe en la base;
//   - pertinencia y confianza se mezclan (pertinencia ∉ alta/media/baja,
//     o confianza no es un estado de evidencia);
//   - la confianza no es el estado de evidencia de alguna afirmación citada;
//   - un paso con evidencia sugerida o pendiente no es de verificación (regla 3);
//   - un paso apoyado en registros DEMO- no está marcado como simulado (regla 6);
//   - no cubre los seis hitos de R01;
//   - la advertencia no es la frase exacta.
// =====================================================================

require_once __DIR__ . '/conexion.php';

const ADVERTENCIA_PLAN = 'El plan no garantiza una solicitud de cotización.';
const CAMPOS_PASO = ['paso', 'accion', 'cargo_o_canal', 'pertinencia', 'confianza',
                     'afirmaciones_citadas', 'es_verificacion', 'simulado'];
const ESTADOS_CONFIANZA = ['Confirmado por el cliente', 'Declarado por el profesional',
    'Corroborado por fuentes independientes', 'Reportado por tercero',
    'Sugerido por PREVERIX', 'Pendiente o en conflicto', 'Validado por el usuario'];
/** Palabras que identifican cada hito de R01 en el texto de la acción. */
const HITOS_R01 = [
    'registro'                => '/regist/u',
    'categoría'               => '/categor/u',
    'interlocutor'            => '/interlocutor|contacto|responsable|identificar al/u',
    'presentación'            => '/presenta|ficha t[eé]cnica|propuesta t[eé]cnica/u',
    'evaluación'              => '/evalua|homolog|calific/u',
    'solicitud de cotización' => '/cotizaci|rfq/u',
];

/**
 * Valida el texto JSON. Devuelve [plan|null, errores[]].
 * $buscarCita (Día 6): función que recibe un código y devuelve ['estados' => [...], 'simulado' => bool]
 * o null. Por defecto consulta la base; las pruebas de PHPUnit pasan una tabla fija.
 */
function validar_plan_r01(string $json, ?callable $buscarCita = null): array
{
    $plan = json_decode($json, true);
    if (!is_array($plan)) {
        return [null, ['El texto no es un JSON válido.']];
    }
    $errores = [];
    $claves = array_keys($plan);
    sort($claves);
    if ($claves !== ['advertencia', 'plan_r01', 'vacios_que_limitan_el_plan']) {
        $errores[] = 'Las claves deben ser exactamente plan_r01, vacios_que_limitan_el_plan y advertencia.';
    }
    if (($plan['advertencia'] ?? null) !== ADVERTENCIA_PLAN) {
        $errores[] = 'La advertencia debe ser exactamente: «' . ADVERTENCIA_PLAN . '»';
    }
    if (!isset($plan['vacios_que_limitan_el_plan']) || !is_array($plan['vacios_que_limitan_el_plan'])) {
        $errores[] = 'vacios_que_limitan_el_plan debe ser una lista.';
    }
    $pasos = $plan['plan_r01'] ?? null;
    if (!is_array($pasos) || count($pasos) < 5 || count($pasos) > 8) {
        $errores[] = 'El plan debe tener entre cinco y ocho pasos.';
        return [null, $errores];
    }

    $buscarCita ??= fn(string $c) => buscar_cita(obtener_conexion(), $c);
    $esperadas = CAMPOS_PASO;
    sort($esperadas);
    $textoAcciones = '';
    foreach (array_values($pasos) as $i => $p) {
        $n = $i + 1;
        if (!is_array($p)) {
            $errores[] = "Paso {$n}: no es un objeto.";
            continue;
        }
        $k = array_keys($p);
        sort($k);
        if ($k !== $esperadas) {
            $errores[] = "Paso {$n}: los campos no coinciden con el esquema obligatorio.";
            continue;
        }
        if ((int) $p['paso'] !== $n) {
            $errores[] = "Paso {$n}: el número de paso debe ser {$n}.";
        }
        if (!is_string($p['accion']) || trim($p['accion']) === '' || !is_string($p['cargo_o_canal']) || trim($p['cargo_o_canal']) === '') {
            $errores[] = "Paso {$n}: accion y cargo_o_canal son obligatorios.";
            continue;
        }
        $textoAcciones .= ' ' . mb_strtolower($p['accion'] . ' ' . $p['cargo_o_canal']);

        // Pertinencia y confianza separadas
        if (!in_array($p['pertinencia'], ['alta', 'media', 'baja'], true)) {
            $errores[] = "Paso {$n}: pertinencia debe ser alta, media o baja (no un estado de evidencia).";
        }
        if (!in_array($p['confianza'], ESTADOS_CONFIANZA, true)) {
            $errores[] = "Paso {$n}: confianza debe ser un estado de evidencia, no alta/media/baja.";
        }
        if (!is_bool($p['es_verificacion']) || !is_bool($p['simulado'])) {
            $errores[] = "Paso {$n}: es_verificacion y simulado deben ser true o false.";
            continue;
        }

        // Citas obligatorias y existentes
        $citas = $p['afirmaciones_citadas'];
        if (!is_array($citas) || !$citas) {
            $errores[] = "Paso {$n}: sin cita. Toda recomendación debe citar una afirmación o un cargo.";
            continue;
        }
        $estadosCitados = [];
        $hayDemo = false;
        foreach ($citas as $codigo) {
            $info = $buscarCita((string) $codigo);
            if (!$info) {
                $errores[] = "Paso {$n}: la cita «{$codigo}» no existe en la base.";
                continue;
            }
            $estadosCitados = array_merge($estadosCitados, $info['estados']);
            $hayDemo = $hayDemo || $info['simulado'];
        }
        if ($estadosCitados && !in_array($p['confianza'], $estadosCitados, true)) {
            $errores[] = "Paso {$n}: la confianza «{$p['confianza']}» no es el estado de ninguna afirmación citada.";
        }
        if (in_array($p['confianza'], ['Sugerido por PREVERIX', 'Pendiente o en conflicto'], true) && !$p['es_verificacion']) {
            $errores[] = "Paso {$n}: con evidencia sugerida o pendiente, el paso debe ser de verificación.";
        }
        if ($hayDemo && !$p['simulado']) {
            $errores[] = "Paso {$n}: cita registros simulados (DEMO-) y no está marcado como simulado.";
        }
    }

    foreach (HITOS_R01 as $hito => $patron) {
        if (!preg_match($patron, $textoAcciones)) {
            $errores[] = "El plan no cubre el hito «{$hito}».";
        }
    }
    return [$errores ? null : $plan, $errores];
}

/** Busca un código citado: afirmación (CL-…) o cargo. Devuelve estados de evidencia y si es simulado. */
function buscar_cita(PDO $pdo, string $codigo): ?array
{
    $codigo = trim($codigo);
    $st = $pdo->prepare('SELECT c.estado_evidencia, f.es_simulada,
                                COALESCE(k.es_simulado, 0) AS cargo_sim, COALESCE(p.es_simulada, 0) AS persona_sim
                           FROM claim c JOIN fuente f ON f.id = c.id_fuente
                           LEFT JOIN cargo k ON k.id = c.id_cargo
                           LEFT JOIN persona p ON p.id = c.id_persona
                          WHERE c.codigo_claim = ? AND c.es_historico = 0');
    $st->execute([$codigo]);
    if ($f = $st->fetch()) {
        return ['estados' => [$f['estado_evidencia']],
                'simulado' => (bool) ($f['es_simulada'] || $f['cargo_sim'] || $f['persona_sim'])];
    }
    $st = $pdo->prepare('SELECT k.es_simulado,
                                (SELECT GROUP_CONCAT(DISTINCT c.estado_evidencia SEPARATOR "|")
                                   FROM claim c WHERE c.id_cargo = k.id AND c.es_historico = 0) AS estados
                           FROM cargo k WHERE k.codigo = ?');
    $st->execute([$codigo]);
    if ($f = $st->fetch()) {
        return ['estados' => $f['estados'] ? explode('|', $f['estados']) : [], 'simulado' => (bool) $f['es_simulado']];
    }
    return null;
}

/** Guarda el plan aceptado: cada paso queda como acción «pendiente». */
function guardar_plan_aceptado(array $plan, string $json): int
{
    $pdo = obtener_conexion();
    $exp = $pdo->query("SELECT id FROM expediente WHERE estado = 'activo' LIMIT 1")->fetchColumn();
    if (!$exp) {
        throw new RuntimeException('No hay expediente activo.');
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO plan_r01 (id_expediente, json_propuesto, vacios_que_limitan, advertencia) VALUES (?, ?, ?, ?)')
            ->execute([$exp, $json, json_encode($plan['vacios_que_limitan_el_plan'], JSON_UNESCAPED_UNICODE), $plan['advertencia']]);
        $idPlan = (int) $pdo->lastInsertId();
        $st = $pdo->prepare('INSERT INTO plan_paso (id_plan, paso, accion, cargo_o_canal, pertinencia, confianza,
                                    afirmaciones_citadas, es_verificacion, simulado, estado)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "pendiente")');
        foreach ($plan['plan_r01'] as $p) {
            $st->execute([$idPlan, $p['paso'], $p['accion'], $p['cargo_o_canal'], $p['pertinencia'], $p['confianza'],
                          implode(', ', $p['afirmaciones_citadas']), (int) $p['es_verificacion'], (int) $p['simulado']]);
        }
        $pdo->commit();
        return $idPlan;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function ultimo_plan(): ?array
{
    $pdo = obtener_conexion();
    $plan = $pdo->query('SELECT * FROM plan_r01 ORDER BY id DESC LIMIT 1')->fetch();
    if (!$plan) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM plan_paso WHERE id_plan = ? ORDER BY paso');
    $st->execute([$plan['id']]);
    $plan['pasos'] = $st->fetchAll();
    return $plan;
}
