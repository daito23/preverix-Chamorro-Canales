-- =====================================================================
-- PREVERIX PMV · Día 3 · database/schema.sql
-- Base de evidencias para MySQL/MariaDB sobre XAMPP (InnoDB, utf8mb4).
--
-- Los invariantes se hacen cumplir EN LA BASE (NOT NULL, FOREIGN KEY,
-- ENUM + CHECK, columnas generadas únicas y triggers). La aplicación
-- valida además, pero no en su lugar.
--
--   INV-1  claim.id_fuente NOT NULL + FOREIGN KEY ........ tabla claim
--   INV-2  cargo.titulo_original / idioma / titulo_es ..... tabla cargo
--   INV-3  cargo, persona y vinculo separados ............ tablas cargo, persona, vinculo
--   INV-4  fuente.fecha_consulta NOT NULL, fecha_dato NULL  tabla fuente
--   INV-5  ENUM + CHECK con 7 estados y 3 vigencias ...... tabla claim
--   INV-6  numero_version + es_historico + triggers ...... tabla claim
--   INV-8  códigos DEMO- con CHECK; sin correo/teléfono ... cargo, persona, fuente
--
-- Importar en phpMyAdmin (pestaña Importar) o con:
--   mysql -u root < database/schema.sql
-- ADVERTENCIA: borra y vuelve a crear la base `preverix`.
-- =====================================================================

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

DROP DATABASE IF EXISTS preverix;
CREATE DATABASE preverix CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE preverix;

-- ---------------------------------------------------------------------
-- 1. organizacion (real: solo datos de fuentes oficiales del cliente)
-- ---------------------------------------------------------------------
CREATE TABLE organizacion (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    razon_social      VARCHAR(200) NOT NULL,
    nombre_comercial  VARCHAR(200) NOT NULL,
    nombre_es         VARCHAR(200) NOT NULL COMMENT 'Alias en español',
    nombre_en         VARCHAR(200) NULL     COMMENT 'Alias en inglés',
    dominio_oficial   VARCHAR(100) NOT NULL,
    tipo              VARCHAR(50)  NOT NULL DEFAULT 'minera',
    creado_en         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. fuente
--    INV-4: fecha_consulta obligatoria; fecha_dato admite nulo.
--    INV-8: una fuente simulada lleva código DEMO-; una real lleva enlace.
-- ---------------------------------------------------------------------
CREATE TABLE fuente (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    codigo          VARCHAR(50)  NOT NULL,
    titulo          VARCHAR(255) NOT NULL,
    url             VARCHAR(500) NULL,
    tipo            ENUM('oficial del cliente','tercero','declaracion_propia','otro') NOT NULL,
    es_simulada     TINYINT(1)   NOT NULL DEFAULT 0,
    fecha_consulta  DATE         NOT NULL,                 -- INV-4: obligatoria
    fecha_dato      DATE         NULL,                     -- INV-4: puede quedar vacía
    creado_en       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_fuente_codigo UNIQUE (codigo),
    CONSTRAINT ck_fuente_tipo CHECK (tipo IN ('oficial del cliente','tercero','declaracion_propia','otro')),
    -- INV-8: lo simulado empieza por DEMO-; lo real no puede usar ese prefijo
    CONSTRAINT ck_fuente_demo CHECK (
        (es_simulada = 1 AND CAST(codigo AS BINARY) LIKE 'DEMO-%')
     OR (es_simulada = 0 AND CAST(codigo AS BINARY) NOT LIKE 'DEMO-%' AND url IS NOT NULL)
    ),
    CONSTRAINT ck_fuente_fechas CHECK (fecha_dato IS NULL OR fecha_dato <= fecha_consulta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. cargo
--    INV-2: título original, idioma y traducción en campos separados.
--    INV-3: no tiene campo de titular (el titular está en vinculo).
-- ---------------------------------------------------------------------
CREATE TABLE cargo (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    codigo            VARCHAR(50)  NOT NULL,
    es_simulado       TINYINT(1)   NOT NULL DEFAULT 1,
    id_organizacion   INT          NOT NULL,
    familia           ENUM('Compras de bienes','Contratos','Materiales y almacenes') NOT NULL,
    nivel             ENUM('Gerencia','Jefatura/Superintendencia','Profesional') NOT NULL,
    titulo_original   VARCHAR(255) NOT NULL,               -- INV-2: tal como aparece en la fuente
    idioma            CHAR(2)      NOT NULL,               -- INV-2: idioma del título
    titulo_es         VARCHAR(255) NULL,                   -- INV-2: traducción, admite nulo
    autoridad_compra  ENUM('pendiente','respaldada por claim') NOT NULL DEFAULT 'pendiente',
    id_fuente_titulo  INT          NOT NULL,
    creado_en         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_cargo_codigo UNIQUE (codigo),
    CONSTRAINT fk_cargo_org    FOREIGN KEY (id_organizacion)  REFERENCES organizacion(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cargo_fuente FOREIGN KEY (id_fuente_titulo) REFERENCES fuente(id)       ON DELETE RESTRICT,
    CONSTRAINT ck_cargo_familia CHECK (familia IN ('Compras de bienes','Contratos','Materiales y almacenes')),
    CONSTRAINT ck_cargo_nivel   CHECK (nivel IN ('Gerencia','Jefatura/Superintendencia','Profesional')),
    -- INV-2: si el título no está en español, la traducción es obligatoria
    CONSTRAINT ck_cargo_traduccion CHECK (idioma = 'es' OR titulo_es IS NOT NULL),
    -- INV-8
    CONSTRAINT ck_cargo_demo CHECK (es_simulado = 0 OR CAST(codigo AS BINARY) LIKE 'DEMO-%')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. persona
--    INV-3: ningún campo de cargo.  INV-8: código DEMO-, sin correo ni teléfono.
-- ---------------------------------------------------------------------
CREATE TABLE persona (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    codigo_demo       VARCHAR(50)  NOT NULL,
    nombre_display    VARCHAR(150) NOT NULL,
    es_simulada       TINYINT(1)   NOT NULL DEFAULT 1,
    id_fuente_origen  INT          NOT NULL,
    creado_en         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_persona_codigo UNIQUE (codigo_demo),
    CONSTRAINT fk_persona_fuente FOREIGN KEY (id_fuente_origen) REFERENCES fuente(id) ON DELETE RESTRICT,
    CONSTRAINT ck_persona_demo CHECK (es_simulada = 0 OR CAST(codigo_demo AS BINARY) LIKE 'DEMO-%')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. vinculo  (INV-3: une persona y cargo; el cargo admite nulo)
-- ---------------------------------------------------------------------
CREATE TABLE vinculo (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    id_persona       INT        NOT NULL,
    id_cargo         INT        NULL,                      -- INV-3: persona sin cargo conocido
    id_organizacion  INT        NOT NULL,
    fecha_inicio     DATE       NULL,
    fecha_fin        DATE       NULL,
    es_vigente       TINYINT(1) NOT NULL DEFAULT 1,
    creado_en        DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vinculo_persona FOREIGN KEY (id_persona)      REFERENCES persona(id)      ON DELETE RESTRICT,
    CONSTRAINT fk_vinculo_cargo   FOREIGN KEY (id_cargo)        REFERENCES cargo(id)        ON DELETE RESTRICT,
    CONSTRAINT fk_vinculo_org     FOREIGN KEY (id_organizacion) REFERENCES organizacion(id) ON DELETE RESTRICT,
    CONSTRAINT ck_vinculo_fechas CHECK (fecha_fin IS NULL OR fecha_inicio IS NULL OR fecha_fin >= fecha_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. expediente (un solo expediente activo)
-- ---------------------------------------------------------------------
CREATE TABLE expediente (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    cliente          VARCHAR(255) NOT NULL,
    pais             VARCHAR(100) NOT NULL,
    oferta           VARCHAR(500) NOT NULL,
    ruta             VARCHAR(100) NOT NULL DEFAULT 'R00 → R01',
    objetivo         VARCHAR(500) NOT NULL,
    estado           ENUM('activo','cerrado') NOT NULL DEFAULT 'activo',
    profundidad      ENUM('estándar')   NOT NULL DEFAULT 'estándar',
    modo             ENUM('desde_cero') NOT NULL DEFAULT 'desde_cero',
    formato_reporte  ENUM('PDF')        NOT NULL DEFAULT 'PDF',
    creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en   DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    -- solo puede haber un expediente activo
    activo_unico     TINYINT GENERATED ALWAYS AS (IF(estado = 'activo', 1, NULL)) STORED,
    CONSTRAINT uq_expediente_activo UNIQUE (activo_unico),
    CONSTRAINT ck_expediente_campos CHECK (
        CHAR_LENGTH(TRIM(cliente)) > 0 AND CHAR_LENGTH(TRIM(pais)) > 0
        AND CHAR_LENGTH(TRIM(oferta)) > 0 AND CHAR_LENGTH(TRIM(objetivo)) > 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. claim (afirmación)
--    INV-1: id_fuente NOT NULL + FK.
--    INV-5: siete estados de evidencia y tres de vigencia (ENUM + CHECK).
--    INV-6: numero_version + es_historico; los triggers impiden cambiar
--           el valor de una afirmación (solo se puede archivar).
-- ---------------------------------------------------------------------
CREATE TABLE claim (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    codigo_claim      VARCHAR(12)  NOT NULL COMMENT 'CL-0001; se comparte entre versiones',
    id_fuente         INT          NOT NULL,               -- INV-1
    id_organizacion   INT          NOT NULL,
    id_cargo          INT          NULL,
    id_persona        INT          NULL,
    id_expediente     INT          NOT NULL,
    atributo          VARCHAR(60)  NOT NULL,
    texto             TEXT         NOT NULL,
    estado_evidencia  ENUM(
        'Confirmado por el cliente',
        'Declarado por el profesional',
        'Corroborado por fuentes independientes',
        'Reportado por tercero',
        'Sugerido por PREVERIX',
        'Pendiente o en conflicto',
        'Validado por el usuario'
    ) NOT NULL,                                            -- INV-5
    estado_vigencia   ENUM('Vigente con evidencia','Vigencia pendiente','Histórico') NOT NULL,  -- INV-5
    numero_version    INT          NOT NULL DEFAULT 1,     -- INV-6
    es_historico      TINYINT(1)   NOT NULL DEFAULT 0,     -- INV-6
    id_version_anterior INT        NULL,
    creado_en         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- INV-6: una sola versión activa por afirmación
    clave_activa      VARCHAR(12)  GENERATED ALWAYS AS (IF(es_historico = 0, codigo_claim, NULL)) STORED,
    CONSTRAINT uq_claim_version UNIQUE (codigo_claim, numero_version),
    CONSTRAINT uq_claim_activa  UNIQUE (clave_activa),
    CONSTRAINT fk_claim_fuente     FOREIGN KEY (id_fuente)       REFERENCES fuente(id)       ON DELETE RESTRICT,
    CONSTRAINT fk_claim_org        FOREIGN KEY (id_organizacion) REFERENCES organizacion(id) ON DELETE RESTRICT,
    CONSTRAINT fk_claim_cargo      FOREIGN KEY (id_cargo)        REFERENCES cargo(id)        ON DELETE RESTRICT,
    CONSTRAINT fk_claim_persona    FOREIGN KEY (id_persona)      REFERENCES persona(id)      ON DELETE RESTRICT,
    CONSTRAINT fk_claim_expediente FOREIGN KEY (id_expediente)   REFERENCES expediente(id)   ON DELETE RESTRICT,
    CONSTRAINT fk_claim_anterior   FOREIGN KEY (id_version_anterior) REFERENCES claim(id)    ON DELETE RESTRICT,
    CONSTRAINT ck_claim_evidencia CHECK (estado_evidencia IN (
        'Confirmado por el cliente','Declarado por el profesional',
        'Corroborado por fuentes independientes','Reportado por tercero',
        'Sugerido por PREVERIX','Pendiente o en conflicto','Validado por el usuario')),
    CONSTRAINT ck_claim_vigencia CHECK (estado_vigencia IN ('Vigente con evidencia','Vigencia pendiente','Histórico')),
    CONSTRAINT ck_claim_version  CHECK (numero_version >= 1),
    CONSTRAINT ck_claim_objetivo CHECK (id_cargo IS NULL OR id_persona IS NULL),
    CONSTRAINT ck_claim_texto    CHECK (CHAR_LENGTH(TRIM(texto)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. celda_matriz (sección F del D0)
-- ---------------------------------------------------------------------
CREATE TABLE celda_matriz (
    id                    INT AUTO_INCREMENT PRIMARY KEY,
    id_expediente         INT NOT NULL,
    familia               ENUM('Compras de bienes','Contratos','Materiales y almacenes') NOT NULL,
    nivel                 ENUM('Gerencia','Jefatura/Superintendencia','Profesional') NOT NULL,
    codigo                VARCHAR(3) NULL COMMENT 'C1, C2, C3 para las críticas',
    prioridad             ENUM('alta','media','baja') NULL,
    es_critica            TINYINT(1) NOT NULL DEFAULT 0,
    aplica                TINYINT(1) NOT NULL DEFAULT 1,
    estado_investigacion  ENUM('sin_investigar','en_investigacion','cubierta','vacia','sin_resultados_en_esta_consulta')
                          NOT NULL DEFAULT 'sin_investigar',
    creado_en             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_celda UNIQUE (id_expediente, familia, nivel),
    CONSTRAINT fk_celda_expediente FOREIGN KEY (id_expediente) REFERENCES expediente(id) ON DELETE RESTRICT,
    CONSTRAINT ck_celda_prioridad CHECK (aplica = 0 OR prioridad IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. accion (hitos del plan R01)
-- ---------------------------------------------------------------------
CREATE TABLE accion (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    id_expediente      INT NOT NULL,
    orden              TINYINT NOT NULL,
    hito               ENUM('registro','categoría','interlocutor','presentación','evaluación','solicitud de cotización') NOT NULL,
    id_cargo           INT NULL,
    descripcion        TEXT NOT NULL,
    responsable        VARCHAR(150) NOT NULL,
    fecha_objetivo     DATE NULL,
    canal              VARCHAR(255) NOT NULL,
    estado             ENUM('pendiente','en gestión','completado','bloqueado','no requerido') NOT NULL DEFAULT 'pendiente',
    pertinencia        TEXT NULL,
    confianza          ENUM('alta','media','baja') NULL,
    id_claim_respaldo  INT NULL,
    creado_en          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_accion_hito UNIQUE (id_expediente, hito),
    CONSTRAINT fk_accion_expediente FOREIGN KEY (id_expediente)     REFERENCES expediente(id) ON DELETE RESTRICT,
    CONSTRAINT fk_accion_cargo      FOREIGN KEY (id_cargo)          REFERENCES cargo(id)      ON DELETE RESTRICT,
    CONSTRAINT fk_accion_claim      FOREIGN KEY (id_claim_respaldo) REFERENCES claim(id)      ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Registros auxiliares del diseño
-- ---------------------------------------------------------------------
CREATE TABLE validacion_usuario (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    id_claim    INT NOT NULL,
    autor       VARCHAR(100) NOT NULL,
    texto_nota  VARCHAR(500) NOT NULL,
    creado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_validacion_claim FOREIGN KEY (id_claim) REFERENCES claim(id) ON DELETE RESTRICT,
    CONSTRAINT ck_validacion_nota CHECK (CHAR_LENGTH(TRIM(texto_nota)) BETWEEN 1 AND 500)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rechazo_claim (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    causa                VARCHAR(100) NOT NULL,
    detalle              TEXT NULL,
    id_claim_rechazado   INT NULL,
    creado_en            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- INV-6 en la base: una afirmación no se sobrescribe ni se borra.
-- El único UPDATE permitido es archivarla (es_historico 0 → 1).
-- ---------------------------------------------------------------------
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
            AND NEW.estado_evidencia <=> OLD.estado_evidencia AND NEW.estado_vigencia <=> OLD.estado_vigencia
            AND NEW.numero_version <=> OLD.numero_version) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'INV-6: no se puede cambiar el valor de una afirmacion; inserte una version nueva.';
    END IF;
END$$

CREATE TRIGGER trg_claim_no_borrar
BEFORE DELETE ON claim
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'INV-6: las afirmaciones no se borran; se archivan como historicas.';
END$$

DELIMITER ;
