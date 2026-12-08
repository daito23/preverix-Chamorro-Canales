-- =====================================================================
-- PREVERIX PMV · Día 4 · database/dia4.sql
-- Migración sobre la base del Día 3: NO borra datos.
-- Importar DESPUÉS de schema.sql y seed.sql (phpMyAdmin → Importar).
--
-- Enmiendas al diseño (ver design.md, «Enmiendas del Día 4»):
--   D4-01  Tabla extraccion: cada ejecución del extractor.
--   D4-02  Tabla descarte: registro de descartes con la regla VR (VR-8).
--   D4-03  claim: texto_literal, idioma, traduccion_es, id_extraccion, huella.
--   D4-04  Trigger INV-6 actualizado para cubrir las columnas nuevas.
--   D4-05  Fuentes de prueba DEMO-F-A, DEMO-F-B y DEMO-F-C.
-- El tipo de fuente ya existía (fuente.tipo); no requiere enmienda.
-- =====================================================================

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
USE preverix;

-- ---------------------------------------------------------------------
-- D4-01 · extraccion: una fila por cada vez que se procesa un texto
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS extraccion (
    id                       INT AUTO_INCREMENT PRIMARY KEY,
    id_fuente                INT          NOT NULL,
    id_expediente            INT          NOT NULL,
    version_prompt           VARCHAR(40)  NOT NULL,
    proveedor                VARCHAR(20)  NOT NULL,
    modelo                   VARCHAR(80)  NOT NULL,
    texto_fuente             MEDIUMTEXT   NOT NULL,
    respuesta_json           MEDIUMTEXT   NULL,
    instrucciones_detectadas TEXT         NULL,
    intentos                 TINYINT      NOT NULL DEFAULT 1,
    propuestas               INT          NOT NULL DEFAULT 0,
    aceptadas                INT          NOT NULL DEFAULT 0,
    descartadas              INT          NOT NULL DEFAULT 0,
    estado                   ENUM('completada','fallida') NOT NULL DEFAULT 'completada',
    creado_en                DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_extraccion_fuente     FOREIGN KEY (id_fuente)     REFERENCES fuente(id)     ON DELETE RESTRICT,
    CONSTRAINT fk_extraccion_expediente FOREIGN KEY (id_expediente) REFERENCES expediente(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- D4-02 · descarte: VR-8, toda afirmación rechazada con la regla que la rechazó
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS descarte (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    id_extraccion    INT          NOT NULL,
    id_fuente        INT          NOT NULL,
    regla            ENUM('VR-1','VR-2','VR-3','VR-4','VR-5','VR-6','VR-7') NOT NULL,
    motivo           VARCHAR(500) NOT NULL,
    afirmacion_json  TEXT         NULL,
    creado_en        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_descarte_extraccion FOREIGN KEY (id_extraccion) REFERENCES extraccion(id) ON DELETE RESTRICT,
    CONSTRAINT fk_descarte_fuente     FOREIGN KEY (id_fuente)     REFERENCES fuente(id)     ON DELETE RESTRICT,
    CONSTRAINT ck_descarte_motivo CHECK (CHAR_LENGTH(TRIM(motivo)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- D4-03 · claim: datos de la extracción
--   texto_literal  fragmento exacto de la fuente (VR-2)
--   idioma / traduccion_es  INV-2 también para afirmaciones (Texto B)
--   huella  SHA-256 de sujeto + atributo + valor + fuente (VR-7, índice único)
-- ---------------------------------------------------------------------
ALTER TABLE claim
    ADD COLUMN IF NOT EXISTS texto_literal TEXT         NULL AFTER texto,
    ADD COLUMN IF NOT EXISTS idioma        CHAR(2)      NULL AFTER texto_literal,
    ADD COLUMN IF NOT EXISTS traduccion_es VARCHAR(255) NULL AFTER idioma,
    ADD COLUMN IF NOT EXISTS id_extraccion INT          NULL AFTER traduccion_es,
    ADD COLUMN IF NOT EXISTS huella        CHAR(64)     NULL AFTER id_extraccion;

ALTER TABLE claim
    ADD UNIQUE INDEX IF NOT EXISTS uq_claim_huella (huella),
    ADD CONSTRAINT fk_claim_extraccion FOREIGN KEY IF NOT EXISTS (id_extraccion) REFERENCES extraccion(id) ON DELETE RESTRICT;

ALTER TABLE claim DROP CONSTRAINT IF EXISTS ck_claim_idioma;
ALTER TABLE claim ADD CONSTRAINT ck_claim_idioma CHECK (idioma IS NULL OR idioma = 'es' OR traduccion_es IS NOT NULL);

-- ---------------------------------------------------------------------
-- D4-04 · INV-6: el trigger también protege las columnas nuevas
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_claim_no_sobrescribir;
DELIMITER $$
CREATE TRIGGER trg_claim_no_sobrescribir
BEFORE UPDATE ON claim
FOR EACH ROW
BEGIN
    IF NOT (OLD.es_historico = 0 AND NEW.es_historico = 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'INV-6: una afirmacion solo puede pasar a historico; para corregirla inserte una version nueva.';
    END IF;
    IF NOT (NEW.codigo_claim <=> OLD.codigo_claim AND NEW.id_fuente <=> OLD.id_fuente
            AND NEW.id_organizacion <=> OLD.id_organizacion AND NEW.id_cargo <=> OLD.id_cargo
            AND NEW.id_persona <=> OLD.id_persona AND NEW.id_expediente <=> OLD.id_expediente
            AND NEW.atributo <=> OLD.atributo AND NEW.texto <=> OLD.texto
            AND NEW.texto_literal <=> OLD.texto_literal AND NEW.idioma <=> OLD.idioma
            AND NEW.traduccion_es <=> OLD.traduccion_es AND NEW.id_extraccion <=> OLD.id_extraccion
            AND NEW.huella <=> OLD.huella
            AND NEW.estado_evidencia <=> OLD.estado_evidencia AND NEW.estado_vigencia <=> OLD.estado_vigencia
            AND NEW.numero_version <=> OLD.numero_version) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'INV-6: no se puede cambiar el valor de una afirmacion; inserte una version nueva.';
    END IF;
END$$
DELIMITER ;

-- ---------------------------------------------------------------------
-- D4-05 · Fuentes de prueba del Documento 4 (simuladas)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO fuente (codigo, titulo, url, tipo, es_simulada, fecha_consulta, fecha_dato) VALUES
('DEMO-F-A', 'Texto A · Comunicado de nueva organización de Cadena de Suministro (simulado)', NULL, 'oficial del cliente', 1, '2026-12-07', '2026-08-12'),
('DEMO-F-B', 'Texto B · Perfil profesional declarado (simulado)',                            NULL, 'declaracion_propia',  1, '2026-12-07', NULL),
('DEMO-F-C', 'Texto C · Aviso en portal de empleo (simulado)',                               NULL, 'tercero',             1, '2026-12-07', '2026-11-03');
