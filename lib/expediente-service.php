<?php
// PREVERIX · Servicio del expediente (P1).
// Un solo expediente activo (la base lo garantiza con uq_expediente_activo).
// Al crearlo se generan las 9 celdas de la matriz F del D0 en la misma transacción.

require_once __DIR__ . '/conexion.php';

const CAMPOS_OBLIGATORIOS = [
    'cliente'  => 'Cliente',
    'pais'     => 'País',
    'oferta'   => 'Oferta',
    'objetivo' => 'Objetivo',
    'ruta'     => 'Ruta',
];

function obtener_expediente_activo(): ?array
{
    $fila = obtener_conexion()->query("SELECT * FROM expediente WHERE estado = 'activo' LIMIT 1")->fetch();
    return $fila ?: null;
}

/** Un mensaje por cada campo obligatorio vacío. */
function validar_expediente(array $d): array
{
    $errores = [];
    foreach (CAMPOS_OBLIGATORIOS as $campo => $etiqueta) {
        if (trim($d[$campo] ?? '') === '') {
            $errores[$campo] = "El campo «{$etiqueta}» es obligatorio.";
        }
    }
    return $errores;
}

/** Crea o actualiza el expediente activo. Devuelve su id. */
function guardar_expediente(array $d): int
{
    $pdo = obtener_conexion();
    $valores = [
        ':cliente'  => trim($d['cliente']),
        ':pais'     => trim($d['pais']),
        ':oferta'   => trim($d['oferta']),
        ':ruta'     => trim($d['ruta']),
        ':objetivo' => trim($d['objetivo']),
    ];

    $activo = obtener_expediente_activo();
    if ($activo) {
        // Edición: creado_en no se toca.
        $valores[':id'] = $activo['id'];
        $pdo->prepare('UPDATE expediente SET cliente = :cliente, pais = :pais, oferta = :oferta,
                              ruta = :ruta, objetivo = :objetivo WHERE id = :id')->execute($valores);
        return (int) $activo['id'];
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO expediente (cliente, pais, oferta, ruta, objetivo)
                       VALUES (:cliente, :pais, :oferta, :ruta, :objetivo)')->execute($valores);
        $id = (int) $pdo->lastInsertId();
        generar_celdas_matriz($pdo, $id);
        $pdo->commit();
        return $id;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** Matriz F del D0: 9 celdas; C1, C2, C3 críticas; Materiales × Gerencia no aplica. */
function generar_celdas_matriz(PDO $pdo, int $id_expediente): void
{
    $celdas = [
        ['Compras de bienes',      'Gerencia',                  null, 'media', 0, 1],
        ['Compras de bienes',      'Jefatura/Superintendencia', 'C1', 'alta',  1, 1],
        ['Compras de bienes',      'Profesional',               'C2', 'alta',  1, 1],
        ['Contratos',              'Gerencia',                  null, 'baja',  0, 1],
        ['Contratos',              'Jefatura/Superintendencia', null, 'media', 0, 1],
        ['Contratos',              'Profesional',               null, 'media', 0, 1],
        ['Materiales y almacenes', 'Gerencia',                  null, null,    0, 0],
        ['Materiales y almacenes', 'Jefatura/Superintendencia', 'C3', 'alta',  1, 1],
        ['Materiales y almacenes', 'Profesional',               null, 'baja',  0, 1],
    ];
    $st = $pdo->prepare('INSERT INTO celda_matriz (id_expediente, familia, nivel, codigo, prioridad, es_critica, aplica)
                         VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($celdas as $c) {
        $st->execute(array_merge([$id_expediente], $c));
    }
}

function celdas_matriz(int $id_expediente): array
{
    $st = obtener_conexion()->prepare('SELECT * FROM celda_matriz WHERE id_expediente = ?
        ORDER BY FIELD(familia, "Compras de bienes", "Contratos", "Materiales y almacenes"),
                 FIELD(nivel, "Gerencia", "Jefatura/Superintendencia", "Profesional")');
    $st->execute([$id_expediente]);
    return $st->fetchAll();
}
