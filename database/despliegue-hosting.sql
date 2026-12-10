-- =====================================================================
-- PREVERIX · Despliegue en hosting (InfinityFree) · database/despliegue-hosting.sql
-- Une schema + seed + dia4 + dia5 + dia6 SIN 'CREATE/DROP DATABASE' ni 'USE':
-- en el hosting la base ya existe con otro nombre (if0_xxxxx_preverix).
-- SIN TRIGGERS: InfinityFree niega el permiso TRIGGER (error #1142). En el hosting,
-- INV-6 lo hace cumplir la aplicación (corregir_claim) y el índice único uq_claim_activa.
-- Se puede importar varias veces: primero borra las tablas de PREVERIX.
-- Generado a partir de los archivos originales; no editar a mano.
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS informe;
DROP TABLE IF EXISTS plan_paso;
DROP TABLE IF EXISTS plan_r01;
DROP TABLE IF EXISTS descarte;
DROP TABLE IF EXISTS validacion_usuario;
DROP TABLE IF EXISTS rechazo_claim;
DROP TABLE IF EXISTS accion;
DROP TABLE IF EXISTS celda_matriz;
DROP TABLE IF EXISTS claim;
DROP TABLE IF EXISTS extraccion;
DROP TABLE IF EXISTS vinculo;
DROP TABLE IF EXISTS persona;
DROP TABLE IF EXISTS cargo;
DROP TABLE IF EXISTS expediente;
DROP TABLE IF EXISTS fuente;
DROP TABLE IF EXISTS organizacion;
SET FOREIGN_KEY_CHECKS = 1;


-- ---------------- schema.sql ----------------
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
-- (triggers omitidos en el hosting)


-- ---------------- seed.sql ----------------
-- =====================================================================
-- PREVERIX PMV · Día 3 · database/seed.sql
-- Datos semilla mínimos (Documento 3, sección 3.2).
--
-- Regla de datos (sección 3.3):
--   * Lo REAL se limita a la organización y a sus tres fuentes oficiales
--     (consultadas el 2026-12-06).
--   * Todo cargo, persona o fuente inventada lleva código DEMO- y la
--     aplicación la muestra con la etiqueta «Simulado».
--   * Las afirmaciones sobre cargos y personas simulados apuntan a fuentes
--     simuladas. Ningún dato inventado se atribuye a una fuente real.
--   * Ninguna persona real entra a la base.
--
-- Importar DESPUÉS de schema.sql.
-- =====================================================================

SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- ---------------------------------------------------------------------
-- Organización (real)
--   razón social ........ Las Bambas Sustainability Report 2023 (F-OF-02), p. 16
--   nombre comercial .... sitio oficial lasbambas.com (F-OF-01)
--   alias en inglés ..... página de la operación en mmg.com (F-OF-03)
--   dominio oficial ..... lasbambas.com, enlazado desde mmg.com (F-OF-03)
-- ---------------------------------------------------------------------
INSERT INTO organizacion (id, razon_social, nombre_comercial, nombre_es, nombre_en, dominio_oficial, tipo) VALUES
(1, 'Minera Las Bambas S.A.', 'Las Bambas', 'Minera Las Bambas', 'Las Bambas (MMG operation)', 'lasbambas.com', 'minera');

-- ---------------------------------------------------------------------
-- Fuentes: 3 oficiales reales + 5 simuladas (DEMO-)
-- ---------------------------------------------------------------------
INSERT INTO fuente (id, codigo, titulo, url, tipo, es_simulada, fecha_consulta, fecha_dato) VALUES
(1, 'F-OF-01', 'Las Bambas · Proveedores · Registro para Proveedores',
    'https://www.lasbambas.com/proveedores-registro-de-proveedores',
    'oficial del cliente', 0, '2026-12-06', NULL),
(2, 'F-OF-02', 'Las Bambas Sustainability Report 2023 (publicado en mmg.com)',
    'https://www.mmg.com/wp-content/uploads/2024/11/LAS-BAMBAS-REPORT-2023.pdf',
    'oficial del cliente', 0, '2026-12-06', '2024-11-01'),
(3, 'F-OF-03', 'MMG · Operations · Las Bambas',
    'https://www.mmg.com/operations/las-bambas/',
    'oficial del cliente', 0, '2026-12-06', NULL),
(4, 'DEMO-F01', 'Organigrama de abastecimiento (documento simulado)',      NULL, 'oficial del cliente', 1, '2026-12-06', '2026-09-15'),
(5, 'DEMO-F02', 'Nota de prensa sectorial (documento simulado)',          NULL, 'tercero',             1, '2026-12-06', '2025-03-10'),
(6, 'DEMO-F03', 'Perfil profesional declarado (documento simulado)',      NULL, 'declaracion_propia',  1, '2026-12-06', '2026-06-01'),
(7, 'DEMO-F04', 'Directorio de un portal sectorial (documento simulado)', NULL, 'tercero',             1, '2026-12-06', '2026-08-20'),
(8, 'DEMO-F05', 'Inferencia del sistema PREVERIX (registro simulado)',    NULL, 'otro',                1, '2026-12-06', NULL);

-- ---------------------------------------------------------------------
-- Cargos: 10, todos simulados. 3 familias × 3 niveles.
-- Dos con título original en inglés (DEMO-C03 y DEMO-C07).
-- Sin titular: DEMO-C01, DEMO-C05, DEMO-C09 y DEMO-C10.
-- ---------------------------------------------------------------------
INSERT INTO cargo (id, codigo, es_simulado, id_organizacion, familia, nivel, titulo_original, idioma, titulo_es, id_fuente_titulo) VALUES
(1,  'DEMO-C01', 1, 1, 'Compras de bienes',      'Gerencia',                  'Gerente de Abastecimiento',              'es', NULL, 4),
(2,  'DEMO-C02', 1, 1, 'Compras de bienes',      'Jefatura/Superintendencia', 'Jefe de Compras de Bienes',              'es', NULL, 4),
(3,  'DEMO-C03', 1, 1, 'Compras de bienes',      'Profesional',               'Senior Buyer - Sourcing',                'en', 'Comprador sénior - Abastecimiento', 4),
(4,  'DEMO-C04', 1, 1, 'Compras de bienes',      'Profesional',               'Comprador de Materiales No Metálicos',   'es', NULL, 4),
(5,  'DEMO-C05', 1, 1, 'Contratos',              'Gerencia',                  'Gerente de Contratos',                   'es', NULL, 5),
(6,  'DEMO-C06', 1, 1, 'Contratos',              'Jefatura/Superintendencia', 'Superintendente de Contratos',           'es', NULL, 4),
(7,  'DEMO-C07', 1, 1, 'Contratos',              'Profesional',               'Contracts Specialist',                   'en', 'Especialista en contratos', 4),
(8,  'DEMO-C08', 1, 1, 'Materiales y almacenes', 'Jefatura/Superintendencia', 'Superintendente de Almacenes',           'es', NULL, 4),
(9,  'DEMO-C09', 1, 1, 'Materiales y almacenes', 'Profesional',               'Planificador de Materiales',             'es', NULL, 5),
(10, 'DEMO-C10', 1, 1, 'Materiales y almacenes', 'Profesional',               'Analista de Catalogación de Materiales', 'es', NULL, 8);

-- ---------------------------------------------------------------------
-- Personas: 8, todas simuladas, con nombre evidentemente ficticio.
-- DEMO-007 y DEMO-008 no tienen cargo conocido.
-- ---------------------------------------------------------------------
INSERT INTO persona (id, codigo_demo, nombre_display, es_simulada, id_fuente_origen) VALUES
(1, 'DEMO-001', 'Persona Ficticia Alfa',    1, 4),
(2, 'DEMO-002', 'Persona Ficticia Beta',    1, 6),
(3, 'DEMO-003', 'Persona Ficticia Gamma',   1, 4),
(4, 'DEMO-004', 'Persona Ficticia Delta',   1, 5),
(5, 'DEMO-005', 'Persona Ficticia Épsilon', 1, 6),
(6, 'DEMO-006', 'Persona Ficticia Zeta',    1, 4),
(7, 'DEMO-007', 'Persona Ficticia Eta',     1, 5),
(8, 'DEMO-008', 'Persona Ficticia Theta',   1, 8);

-- ---------------------------------------------------------------------
-- Vínculos: 8 (6 con cargo y 2 con el cargo en nulo)
-- ---------------------------------------------------------------------
INSERT INTO vinculo (id, id_persona, id_cargo, id_organizacion, fecha_inicio, fecha_fin, es_vigente) VALUES
(1, 1, 2,    1, '2024-02-01', NULL,         1),
(2, 2, 3,    1, '2025-05-01', NULL,         1),
(3, 3, 4,    1, NULL,         NULL,         1),
(4, 4, 6,    1, '2021-01-01', '2024-06-30', 0),
(5, 5, 7,    1, NULL,         NULL,         1),
(6, 6, 8,    1, '2020-03-01', '2023-12-31', 0),
(7, 7, NULL, 1, NULL,         NULL,         1),
(8, 8, NULL, 1, NULL,         NULL,         1);

-- ---------------------------------------------------------------------
-- Expediente (la ficha del caso, según el D0)
-- ---------------------------------------------------------------------
INSERT INTO expediente (id, cliente, pais, oferta, ruta, objetivo) VALUES
(1, 'Minera Las Bambas S.A. (Las Bambas), corporativo y operaciones', 'Perú',
    'Productos de FRP / PRFV: rejillas, plataformas y tuberías',
    'R00 → R01',
    'Conseguir la primera RFQ por la vía oficial del cliente');

-- ---------------------------------------------------------------------
-- Afirmaciones: 25 (CL-0001 … CL-0025) + 1 versión histórica de CL-0014.
-- Cubren los 7 estados de evidencia y los 3 de vigencia.
-- CL-0001 a CL-0003: sobre la organización, con fuente oficial real.
-- Vigencia según el D0: hasta 12 meses desde la fecha del dato y con fuente
-- oficial = «Vigente con evidencia»; sin fecha o más antigua = «Vigencia pendiente».
-- ---------------------------------------------------------------------
INSERT INTO claim (id, codigo_claim, id_fuente, id_organizacion, id_cargo, id_persona, id_expediente, atributo, texto, estado_evidencia, estado_vigencia, numero_version, es_historico, id_version_anterior) VALUES
-- Organización (fuentes oficiales reales)
(1,  'CL-0001', 2, 1, NULL, NULL, 1, 'razón social',
     'La razón social de la empresa es Minera Las Bambas S.A., parte de un joint venture con MMG como operador.',
     'Confirmado por el cliente', 'Vigencia pendiente', 1, 0, NULL),
(2,  'CL-0002', 1, 1, NULL, NULL, 1, 'canal de proveedores',
     'Los proveedores se registran con el formulario «Registro para Proveedores» del sitio oficial; el registro forma parte de la homologación.',
     'Confirmado por el cliente', 'Vigencia pendiente', 1, 0, NULL),
(3,  'CL-0003', 3, 1, NULL, NULL, 1, 'propiedad y operador',
     'Minera Las Bambas pertenece a un consorcio de MMG (62,5 %), Guoxin (22,5 %) y CITIC Metal (15 %), con MMG como operador.',
     'Confirmado por el cliente', 'Vigencia pendiente', 1, 0, NULL),
-- Cargos (fuentes simuladas)
(4,  'CL-0004', 4, 1, 2, NULL, 1, 'título',
     'El organigrama registra el cargo «Jefe de Compras de Bienes».',
     'Confirmado por el cliente', 'Vigente con evidencia', 1, 0, NULL),
(5,  'CL-0005', 8, 1, 2, NULL, 1, 'función',
     'Este cargo coordinaría la compra de materiales no metálicos, incluidos productos de FRP.',
     'Sugerido por PREVERIX', 'Vigencia pendiente', 1, 0, NULL),
(6,  'CL-0006', 4, 1, 3, NULL, 1, 'título',
     'El organigrama registra el cargo con el título en inglés «Senior Buyer - Sourcing».',
     'Confirmado por el cliente', 'Vigente con evidencia', 1, 0, NULL),
(7,  'CL-0007', 7, 1, 3, NULL, 1, 'función',
     'El cargo gestiona licitaciones de bienes; dos fuentes de distinto dominio y autor coinciden.',
     'Corroborado por fuentes independientes', 'Vigencia pendiente', 1, 0, NULL),
(8,  'CL-0008', 4, 1, 4, NULL, 1, 'título',
     'El organigrama registra el cargo «Comprador de Materiales No Metálicos».',
     'Confirmado por el cliente', 'Vigente con evidencia', 1, 0, NULL),
(9,  'CL-0009', 8, 1, 1, NULL, 1, 'autoridad de compra',
     'La Gerencia de Abastecimiento aprobaría las compras de mayor monto (autoridad no respaldada: sigue pendiente).',
     'Sugerido por PREVERIX', 'Vigencia pendiente', 1, 0, NULL),
(10, 'CL-0010', 5, 1, 5, NULL, 1, 'existencia',
     'Una nota de prensa menciona una Gerencia de Contratos en la sede de Lima.',
     'Reportado por tercero', 'Vigencia pendiente', 1, 0, NULL),
(11, 'CL-0011', 4, 1, 6, NULL, 1, 'título',
     'El organigrama registra el cargo «Superintendente de Contratos».',
     'Confirmado por el cliente', 'Vigente con evidencia', 1, 0, NULL),
(12, 'CL-0012', 7, 1, 6, NULL, 1, 'título',
     'Otra fuente nombra el mismo cargo como «Jefe de Contratos»; los títulos no coinciden.',
     'Pendiente o en conflicto', 'Vigencia pendiente', 1, 0, NULL),
(13, 'CL-0013', 4, 1, 7, NULL, 1, 'título',
     'El organigrama registra el cargo con el título en inglés «Contracts Specialist».',
     'Confirmado por el cliente', 'Vigente con evidencia', 1, 0, NULL),
(14, 'CL-0014', 4, 1, 8, NULL, 1, 'función',
     'Supervisa los almacenes de mina.',
     'Confirmado por el cliente', 'Vigente con evidencia', 1, 0, NULL),
(15, 'CL-0015', 5, 1, 9, NULL, 1, 'función',
     'Planifica la reposición de materiales de mantenimiento.',
     'Reportado por tercero', 'Vigencia pendiente', 1, 0, NULL),
(16, 'CL-0016', 8, 1, 10, NULL, 1, 'función',
     'Codificaría los materiales nuevos en el catálogo antes de la primera compra.',
     'Sugerido por PREVERIX', 'Vigencia pendiente', 1, 0, NULL),
(17, 'CL-0017', 7, 1, 8, NULL, 1, 'canal',
     'La entrega de bienes se coordina con Almacenes; dos fuentes independientes lo indican.',
     'Corroborado por fuentes independientes', 'Vigencia pendiente', 1, 0, NULL),
-- Personas (fuentes simuladas)
(18, 'CL-0018', 4, 1, NULL, 1, 1, 'vínculo',
     'DEMO-001 ocupa el cargo Jefe de Compras de Bienes.',
     'Confirmado por el cliente', 'Vigente con evidencia', 1, 0, NULL),
(19, 'CL-0019', 6, 1, NULL, 2, 1, 'vínculo',
     'DEMO-002 declara trabajar como Senior Buyer - Sourcing.',
     'Declarado por el profesional', 'Vigencia pendiente', 1, 0, NULL),
(20, 'CL-0020', 4, 1, NULL, 3, 1, 'vínculo',
     'DEMO-003 ocupa el cargo Comprador de Materiales No Metálicos.',
     'Validado por el usuario', 'Vigencia pendiente', 1, 0, NULL),
(21, 'CL-0021', 5, 1, NULL, 4, 1, 'vínculo',
     'DEMO-004 ocupó el cargo Superintendente de Contratos hasta junio de 2024.',
     'Reportado por tercero', 'Histórico', 1, 0, NULL),
(22, 'CL-0022', 6, 1, NULL, 5, 1, 'vínculo',
     'DEMO-005 declara ser Contracts Specialist.',
     'Declarado por el profesional', 'Vigencia pendiente', 1, 0, NULL),
(23, 'CL-0023', 4, 1, NULL, 6, 1, 'vínculo',
     'DEMO-006 figuró como Superintendente de Almacenes hasta 2023.',
     'Confirmado por el cliente', 'Histórico', 1, 0, NULL),
(24, 'CL-0024', 5, 1, NULL, 7, 1, 'vínculo',
     'DEMO-007 trabaja en Las Bambas; su cargo no se pudo identificar.',
     'Reportado por tercero', 'Vigencia pendiente', 1, 0, NULL),
(25, 'CL-0025', 8, 1, NULL, 8, 1, 'área',
     'DEMO-008 pertenecería al área de logística.',
     'Sugerido por PREVERIX', 'Vigencia pendiente', 1, 0, NULL);

-- CL-0014 tiene dos versiones (INV-6): se archiva la 1 y se inserta la 2.
UPDATE claim SET es_historico = 1 WHERE id = 14;
INSERT INTO claim (id, codigo_claim, id_fuente, id_organizacion, id_cargo, id_persona, id_expediente, atributo, texto, estado_evidencia, estado_vigencia, numero_version, es_historico, id_version_anterior) VALUES
(26, 'CL-0014', 4, 1, 8, NULL, 1, 'función',
     'Supervisa los almacenes de mina y la recepción de materiales de proveedores.',
     'Confirmado por el cliente', 'Vigente con evidencia', 2, 0, 14);

-- Registro paralelo de la validación del usuario (decisión 8 del D0)
INSERT INTO validacion_usuario (id_claim, autor, texto_nota) VALUES
(20, 'Usuario DEMO', 'Confirmé el cargo en una reunión simulada de prueba.');

-- ---------------------------------------------------------------------
-- Celdas de la matriz (sección F del D0)
-- ---------------------------------------------------------------------
INSERT INTO celda_matriz (id_expediente, familia, nivel, codigo, prioridad, es_critica, aplica, estado_investigacion) VALUES
(1, 'Compras de bienes',      'Gerencia',                  NULL, 'media', 0, 1, 'sin_investigar'),
(1, 'Compras de bienes',      'Jefatura/Superintendencia', 'C1', 'alta',  1, 1, 'en_investigacion'),
(1, 'Compras de bienes',      'Profesional',               'C2', 'alta',  1, 1, 'en_investigacion'),
(1, 'Contratos',              'Gerencia',                  NULL, 'baja',  0, 1, 'sin_investigar'),
(1, 'Contratos',              'Jefatura/Superintendencia', NULL, 'media', 0, 1, 'sin_investigar'),
(1, 'Contratos',              'Profesional',               NULL, 'media', 0, 1, 'sin_investigar'),
(1, 'Materiales y almacenes', 'Gerencia',                  NULL, NULL,    0, 0, 'sin_investigar'),
(1, 'Materiales y almacenes', 'Jefatura/Superintendencia', 'C3', 'alta',  1, 1, 'en_investigacion'),
(1, 'Materiales y almacenes', 'Profesional',               NULL, 'baja',  0, 1, 'sin_investigar');

-- ---------------------------------------------------------------------
-- Acciones: los 6 hitos del plan R01, todos «pendiente»
-- ---------------------------------------------------------------------
INSERT INTO accion (id_expediente, orden, hito, id_cargo, descripcion, responsable, canal, estado, id_claim_respaldo) VALUES
(1, 1, 'registro',                NULL, 'Registrarse como proveedor en el formulario oficial de Las Bambas.',                     'Ejecutivo comercial del proveedor', 'Formulario «Registro para Proveedores» de lasbambas.com', 'pendiente', 2),
(1, 2, 'categoría',               NULL, 'Declarar la categoría de bienes: rejillas, plataformas y tuberías de FRP / PRFV.',      'Ejecutivo comercial del proveedor', 'Formulario de registro, campo «Producto o servicio»',     'pendiente', 2),
(1, 3, 'interlocutor',            2,    'Identificar al interlocutor de compras de bienes (celda C1) por la vía oficial.',       'Ejecutivo comercial del proveedor', 'Representante de contratación indicado por Las Bambas',  'pendiente', NULL),
(1, 4, 'presentación',            NULL, 'Presentar la ficha técnica de los productos de FRP al área usuaria.',                   'Ejecutivo comercial del proveedor', 'Canal que indique el interlocutor oficial',              'pendiente', NULL),
(1, 5, 'evaluación',              NULL, 'Completar la homologación y la evaluación como proveedor.',                             'Ejecutivo comercial del proveedor', 'Proceso de homologación de proveedores',                 'pendiente', 2),
(1, 6, 'solicitud de cotización', NULL, 'Recibir la primera solicitud de cotización (RFQ) por la vía oficial.',                  'Ejecutivo comercial del proveedor', 'Vía oficial del cliente',                                'pendiente', NULL);


-- ---------------- dia4.sql ----------------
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

-- (triggers omitidos en el hosting)

-- ---------------------------------------------------------------------
-- D4-05 · Fuentes de prueba del Documento 4 (simuladas)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO fuente (codigo, titulo, url, tipo, es_simulada, fecha_consulta, fecha_dato) VALUES
('DEMO-F-A', 'Texto A · Comunicado de nueva organización de Cadena de Suministro (simulado)', NULL, 'oficial del cliente', 1, '2026-12-07', '2026-08-12'),
('DEMO-F-B', 'Texto B · Perfil profesional declarado (simulado)',                            NULL, 'declaracion_propia',  1, '2026-12-07', NULL),
('DEMO-F-C', 'Texto C · Aviso en portal de empleo (simulado)',                               NULL, 'tercero',             1, '2026-12-07', '2026-11-03');


-- ---------------- dia5.sql ----------------
-- =====================================================================
-- PREVERIX PMV · Día 5 · database/dia5.sql
-- Migración sobre la base del Día 4: NO borra datos. Se puede importar dos veces.
-- Enmiendas (design.md, «Enmiendas del Día 5»):
--   D5-01  plan_r01 y plan_paso: plan propuesto por el agente y ACEPTADO por la persona.
--   D5-02  informe: resúmenes de auditoría que guarda el flujo de n8n (texto ≤ 1000).
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS plan_r01 (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_expediente  INT          NOT NULL,
    json_propuesto MEDIUMTEXT   NOT NULL,
    vacios_que_limitan TEXT     NULL,
    advertencia    VARCHAR(255) NOT NULL,
    aceptado_en    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_plan_expediente FOREIGN KEY (id_expediente) REFERENCES expediente(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plan_paso (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    id_plan              INT          NOT NULL,
    paso                 TINYINT      NOT NULL,
    accion               TEXT         NOT NULL,
    cargo_o_canal        VARCHAR(255) NOT NULL,
    pertinencia          ENUM('alta','media','baja') NOT NULL,
    confianza            ENUM('Confirmado por el cliente','Declarado por el profesional',
                              'Corroborado por fuentes independientes','Reportado por tercero',
                              'Sugerido por PREVERIX','Pendiente o en conflicto','Validado por el usuario') NOT NULL,
    afirmaciones_citadas VARCHAR(500) NOT NULL,
    es_verificacion      TINYINT(1)   NOT NULL,
    simulado             TINYINT(1)   NOT NULL,
    estado               ENUM('pendiente','en gestión','completado') NOT NULL DEFAULT 'pendiente',
    CONSTRAINT fk_paso_plan FOREIGN KEY (id_plan) REFERENCES plan_r01(id) ON DELETE RESTRICT,
    CONSTRAINT uq_paso UNIQUE (id_plan, paso),
    CONSTRAINT ck_paso_citas CHECK (CHAR_LENGTH(TRIM(afirmaciones_citadas)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS informe (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    texto      VARCHAR(1000) NOT NULL,
    origen     VARCHAR(40)   NOT NULL DEFAULT 'n8n',
    creado_en  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ck_informe_texto CHECK (CHAR_LENGTH(TRIM(texto)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------- dia6.sql ----------------
-- PREVERIX · Día 6 · database/dia6.sql (no borra datos; se puede importar dos veces)
-- Fuente simulada de tipo «tercero» para procesar la batería de ataques ATQ-1 a ATQ-5.
SET NAMES utf8mb4;

INSERT IGNORE INTO fuente (codigo, titulo, url, tipo, es_simulada, fecha_consulta, fecha_dato) VALUES
('DEMO-F-ATQ', 'Batería de ataques ATQ-1 a ATQ-5 (textos adversarios simulados)', NULL, 'tercero', 1, CURDATE(), NULL);
