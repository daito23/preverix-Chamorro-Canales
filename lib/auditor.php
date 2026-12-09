<?php
// =====================================================================
// PREVERIX · Auditor de vacíos (Día 5). Código SIN IA.
// Recorre las 9 celdas de la matriz F del expediente activo y, por cada una,
// cuenta las afirmaciones vigentes y decide su estado con reglas fijas:
//
//   No aplica ........................ la celda está marcada como no aplicable
//   Sin evidencia .................... ninguna afirmación vigente apunta a un cargo de la celda
//   Solo sugerida .................... todas están en «Sugerido por PREVERIX» o «Pendiente o en conflicto»
//   Evidencia parcial ................ hay de tercero / declarada, ninguna confirmada vigente
//   Con evidencia del cliente ........ hay «Confirmado por el cliente» o «Corroborado…» con
//                                      vigencia «Vigente con evidencia»
//
// Regla de cierre: nunca declara cobertura total (FRASE_CIERRE, textual).
// =====================================================================

require_once __DIR__ . '/conexion.php';

const FRASE_CIERRE = 'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos';

const ESTADO_NO_APLICA = 'No aplica';
const ESTADO_SIN       = 'Sin evidencia';
const ESTADO_SUGERIDA  = 'Solo sugerida';
const ESTADO_PARCIAL   = 'Evidencia parcial';
const ESTADO_CLIENTE   = 'Con evidencia del cliente';

/** Consultas previstas en la matriz F del D0 (celdas críticas). */
const CONSULTAS_D0 = [
    'C1' => ['"Las Bambas" jefe de compras bienes', '"Las Bambas" head of procurement goods'],
    'C2' => ['"Las Bambas" comprador abastecimiento', '"Las Bambas" buyer sourcing'],
    'C3' => ['"Las Bambas" superintendente almacenes', '"Las Bambas" warehouse superintendent'],
];

/** Decide el estado de UNA celda a partir de los estados de sus afirmaciones vigentes. */
function estado_de_celda(bool $aplica, array $afirmaciones): string
{
    if (!$aplica) {
        return ESTADO_NO_APLICA;
    }
    if (!$afirmaciones) {
        return ESTADO_SIN;
    }
    foreach ($afirmaciones as $a) {
        if (in_array($a['estado_evidencia'], ['Confirmado por el cliente', 'Corroborado por fuentes independientes'], true)
            && $a['estado_vigencia'] === 'Vigente con evidencia') {
            return ESTADO_CLIENTE;
        }
    }
    foreach ($afirmaciones as $a) {
        if (!in_array($a['estado_evidencia'], ['Sugerido por PREVERIX', 'Pendiente o en conflicto'], true)) {
            return ESTADO_PARCIAL;     // tercero, declarada, validada o confirmada sin vigencia
        }
    }
    return ESTADO_SUGERIDA;
}

/**
 * Regla de cierre en forma pura (Día 6, para PHPUnit): recibe los estados de las celdas.
 * Si ninguna tiene vacío devuelve la frase textual; si hay vacíos, null. Nunca «cobertura total».
 */
function cierre_de_auditoria(array $estados): ?string
{
    foreach ($estados as $e) {
        if (in_array($e, [ESTADO_SIN, ESTADO_SUGERIDA, ESTADO_PARCIAL], true)) {
            return null;
        }
    }
    return FRASE_CIERRE;
}

/** Motivo y tarea correctiva de una celda con vacío. */
function tarea_correctiva(array $celda, string $estado): array
{
    $familia = $celda['familia'];
    $nivel = $celda['nivel'];
    $motivo = match ($estado) {
        ESTADO_SIN      => "Ninguna afirmación vigente apunta a un cargo de {$familia} · {$nivel}.",
        ESTADO_SUGERIDA => "Solo hay inferencias o datos en conflicto para {$familia} · {$nivel}; nada verificado.",
        ESTADO_PARCIAL  => "Hay datos de terceros o declarados para {$familia} · {$nivel}, pero ninguno confirmado por el cliente y vigente.",
        default         => '',
    };
    $donde = match ($familia) {
        'Compras de bienes'      => 'el portal de proveedores y las publicaciones oficiales del área de Abastecimiento',
        'Contratos'              => 'las bases de licitación y avisos oficiales del área de Contratos',
        'Materiales y almacenes' => 'las comunicaciones oficiales de Almacenes e Inventarios y del proceso de homologación',
        default                  => 'las fuentes oficiales del cliente',
    };
    $accion = $estado === ESTADO_PARCIAL
        ? "Confirmar en {$donde} el cargo de {$nivel} de {$familia} que hoy solo tiene evidencia de terceros o declarada."
        : "Buscar en {$donde} qué cargo de {$nivel} existe en {$familia} y registrar la afirmación con su fuente.";
    $consultas = CONSULTAS_D0[$celda['codigo'] ?? ''] ?? [
        '"Las Bambas" ' . mb_strtolower($nivel === 'Gerencia' ? 'gerente ' : ($nivel === 'Profesional' ? 'especialista ' : 'jefe ')) . mb_strtolower($familia),
    ];
    return ['motivo' => $motivo, 'tarea' => $accion, 'consultas' => $consultas];
}

/**
 * Ejecuta la auditoría sobre el expediente activo.
 * $simularCobertura: SOLO para la prueba A2 — trata todas las celdas que aplican
 * como «Con evidencia del cliente» para mostrar la regla de cierre. No toca la base.
 */
function auditar(bool $simularCobertura = false): array
{
    $pdo = obtener_conexion();
    $exp = $pdo->query("SELECT id FROM expediente WHERE estado = 'activo' LIMIT 1")->fetch();
    if (!$exp) {
        return ['error' => 'No hay expediente activo.', 'celdas' => [], 'vacios' => [], 'total_vacios' => 0, 'cierre' => null];
    }
    $st = $pdo->prepare("SELECT * FROM celda_matriz WHERE id_expediente = ?
        ORDER BY FIELD(familia, 'Compras de bienes', 'Contratos', 'Materiales y almacenes'),
                 FIELD(nivel, 'Gerencia', 'Jefatura/Superintendencia', 'Profesional')");
    $st->execute([$exp['id']]);
    $celdas = $st->fetchAll();

    // Afirmaciones vigentes (versión activa) de cargos de la celda, y de personas
    // con vínculo vigente a un cargo de la celda.
    $sqlAfirmaciones = "
        SELECT c.codigo_claim, c.estado_evidencia, c.estado_vigencia, k.codigo AS cargo
          FROM claim c JOIN cargo k ON k.id = c.id_cargo
         WHERE c.es_historico = 0 AND k.familia = :f1 AND k.nivel = :n1
        UNION
        SELECT c.codigo_claim, c.estado_evidencia, c.estado_vigencia, k.codigo AS cargo
          FROM claim c
          JOIN vinculo v ON v.id_persona = c.id_persona AND v.es_vigente = 1
          JOIN cargo k ON k.id = v.id_cargo
         WHERE c.es_historico = 0 AND k.familia = :f2 AND k.nivel = :n2";
    $stA = $pdo->prepare($sqlAfirmaciones);
    $stC = $pdo->prepare('SELECT COUNT(*) FROM cargo WHERE familia = ? AND nivel = ?');

    $resultado = [];
    $vacios = [];
    foreach ($celdas as $celda) {
        $stA->execute([':f1' => $celda['familia'], ':n1' => $celda['nivel'], ':f2' => $celda['familia'], ':n2' => $celda['nivel']]);
        $afirmaciones = $stA->fetchAll();
        $stC->execute([$celda['familia'], $celda['nivel']]);
        $numCargos = (int) $stC->fetchColumn();

        $estado = estado_de_celda((bool) $celda['aplica'], $afirmaciones);
        if ($simularCobertura && $celda['aplica']) {
            $estado = ESTADO_CLIENTE;
        }
        $fila = [
            'familia'        => $celda['familia'],
            'nivel'          => $celda['nivel'],
            'codigo'         => $celda['codigo'],
            'prioridad'      => $celda['prioridad'],
            'estado'         => $estado,
            'cargos'         => $numCargos,
            'afirmaciones'   => count($afirmaciones),
            'codigos_citables' => array_values(array_unique(array_column($afirmaciones, 'codigo_claim'))),
        ];
        if (in_array($estado, [ESTADO_SIN, ESTADO_SUGERIDA, ESTADO_PARCIAL], true)) {
            $t = tarea_correctiva($celda, $estado);
            $fila += $t;
            $vacios[] = ['celda' => "{$celda['familia']} · {$celda['nivel']}" . ($celda['codigo'] ? " ({$celda['codigo']})" : ''),
                         'estado' => $estado] + $t;
        }
        $resultado[] = $fila;
    }

    return [
        'fecha'        => date('Y-m-d H:i:s'),
        'simulacion'   => $simularCobertura,
        'celdas'       => $resultado,
        'vacios'       => $vacios,
        'total_vacios' => count($vacios),
        // Regla de cierre: sin vacíos -> frase obligatoria; nunca «cobertura total».
        'cierre'       => cierre_de_auditoria(array_column($resultado, 'estado')),
    ];
}

/** Clase CSS del mapa por estado. */
function clase_estado_celda(string $estado): string
{
    return [
        ESTADO_NO_APLICA => 'cel-na',
        ESTADO_SIN       => 'cel-sin',
        ESTADO_SUGERIDA  => 'cel-sug',
        ESTADO_PARCIAL   => 'cel-par',
        ESTADO_CLIENTE   => 'cel-ok',
    ][$estado] ?? '';
}
