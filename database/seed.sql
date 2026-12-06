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
USE preverix;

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
