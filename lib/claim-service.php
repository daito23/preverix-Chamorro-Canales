<?php
// PREVERIX · Servicio de afirmaciones (claims).
// INV-1: no se guarda una afirmación sin fuente (aquí y, además, en la base).
// INV-5: solo se aceptan los 7 estados de evidencia y las 3 vigencias.
// INV-6: corregir = archivar la versión activa + insertar una versión nueva,
//        en una sola transacción. Nunca se hace UPDATE del valor.

require_once __DIR__ . '/vista.php';

/** Valida los datos del formulario. Devuelve un arreglo campo => mensaje. */
function validar_claim(array $d): array
{
    $errores = [];
    if (empty($d['id_fuente']) || !ctype_digit((string) $d['id_fuente'])) {
        $errores['id_fuente'] = 'La fuente es obligatoria: una afirmación sin fuente no se guarda (INV-1).';
    }
    if (trim($d['texto'] ?? '') === '') {
        $errores['texto'] = 'Escriba el valor de la afirmación.';
    }
    if (trim($d['atributo'] ?? '') === '') {
        $errores['atributo'] = 'Indique el atributo (título, función, vínculo…).';
    }
    if (!in_array($d['estado_evidencia'] ?? '', ESTADOS_EVIDENCIA, true)) {
        $errores['estado_evidencia'] = 'Elija uno de los siete estados de evidencia (INV-5).';
    }
    if (!in_array($d['estado_vigencia'] ?? '', ESTADOS_VIGENCIA, true)) {
        $errores['estado_vigencia'] = 'Elija uno de los tres estados de vigencia (INV-5).';
    }
    if (!empty($d['id_cargo']) && !empty($d['id_persona'])) {
        $errores['objetivo'] = 'Una afirmación se refiere a un cargo o a una persona, no a ambos.';
    }
    return $errores;
}

/** Deja constancia del rechazo (diseño: tabla rechazo_claim). */
function registrar_rechazo(string $causa, string $detalle, ?int $id_claim = null): void
{
    $sql = 'INSERT INTO rechazo_claim (causa, detalle, id_claim_rechazado) VALUES (:causa, :detalle, :id)';
    obtener_conexion()->prepare($sql)->execute([':causa' => $causa, ':detalle' => $detalle, ':id' => $id_claim]);
}

function siguiente_codigo_claim(PDO $pdo): string
{
    $max = (int) $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo_claim, 4) AS UNSIGNED)), 0) FROM claim")->fetchColumn();
    return sprintf('CL-%04d', $max + 1);
}

/** Inserta una afirmación nueva (versión 1). Devuelve el id. */
function registrar_claim(array $d): int
{
    $pdo = obtener_conexion();
    $sql = 'INSERT INTO claim (codigo_claim, id_fuente, id_organizacion, id_cargo, id_persona, id_expediente,
                               atributo, texto, estado_evidencia, estado_vigencia, numero_version, es_historico)
            VALUES (:codigo, :id_fuente, 1, :id_cargo, :id_persona, :id_expediente,
                    :atributo, :texto, :evidencia, :vigencia, 1, 0)';
    $pdo->prepare($sql)->execute([
        ':codigo'        => siguiente_codigo_claim($pdo),
        ':id_fuente'     => (int) $d['id_fuente'],
        ':id_cargo'      => $d['id_cargo'] ?: null,
        ':id_persona'    => $d['id_persona'] ?: null,
        ':id_expediente' => (int) $d['id_expediente'],
        ':atributo'      => trim($d['atributo']),
        ':texto'         => trim($d['texto']),
        ':evidencia'     => $d['estado_evidencia'],
        ':vigencia'      => $d['estado_vigencia'],
    ]);
    return (int) $pdo->lastInsertId();
}

/**
 * Corrige una afirmación (INV-6): en una transacción,
 *   1) archiva la versión activa (es_historico = 1; único UPDATE que permite el trigger)
 *   2) inserta la versión nueva con numero_version + 1.
 * Si algo falla, ROLLBACK y la afirmación original queda intacta.
 */
function corregir_claim(int $id_actual, array $d): int
{
    $pdo = obtener_conexion();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM claim WHERE id = :id FOR UPDATE');
        $st->execute([':id' => $id_actual]);
        $anterior = $st->fetch();
        if (!$anterior) {
            throw new RuntimeException('La afirmación no existe.');
        }
        if ((int) $anterior['es_historico'] === 1) {
            throw new RuntimeException('Esa versión ya es histórica: solo se corrige la versión vigente.');
        }

        $pdo->prepare('UPDATE claim SET es_historico = 1 WHERE id = :id')->execute([':id' => $id_actual]);

        $sql = 'INSERT INTO claim (codigo_claim, id_fuente, id_organizacion, id_cargo, id_persona, id_expediente,
                                   atributo, texto, estado_evidencia, estado_vigencia, numero_version, es_historico,
                                   id_version_anterior)
                VALUES (:codigo, :id_fuente, :id_org, :id_cargo, :id_persona, :id_expediente,
                        :atributo, :texto, :evidencia, :vigencia, :version, 0, :anterior)';
        $pdo->prepare($sql)->execute([
            ':codigo'        => $anterior['codigo_claim'],
            ':id_fuente'     => (int) $d['id_fuente'],
            ':id_org'        => $anterior['id_organizacion'],
            ':id_cargo'      => $anterior['id_cargo'],
            ':id_persona'    => $anterior['id_persona'],
            ':id_expediente' => $anterior['id_expediente'],
            ':atributo'      => trim($d['atributo']),
            ':texto'         => trim($d['texto']),
            ':evidencia'     => $d['estado_evidencia'],
            ':vigencia'      => $d['estado_vigencia'],
            ':version'       => (int) $anterior['numero_version'] + 1,
            ':anterior'      => $id_actual,
        ]);
        $id_nuevo = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $id_nuevo;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** Todas las versiones de una afirmación, de la más nueva a la más antigua. */
function historial_claim(string $codigo_claim): array
{
    $st = obtener_conexion()->prepare(
        'SELECT c.*, f.codigo AS fuente_codigo, f.titulo AS fuente_titulo, f.url AS fuente_url,
                f.es_simulada AS fuente_simulada, f.fecha_dato, f.fecha_consulta
           FROM claim c JOIN fuente f ON f.id = c.id_fuente
          WHERE c.codigo_claim = :codigo
          ORDER BY c.numero_version DESC');
    $st->execute([':codigo' => $codigo_claim]);
    return $st->fetchAll();
}
