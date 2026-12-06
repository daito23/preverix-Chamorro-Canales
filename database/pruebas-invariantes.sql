-- =====================================================================
-- PREVERIX · Día 3 · Pruebas directas de los invariantes en phpMyAdmin
-- Pegue UNA sentencia a la vez en la pestaña SQL de la base `preverix`.
-- Todas deben terminar en ERROR: eso prueba que la base, y no solo el
-- formulario, hace cumplir el invariante.
-- =====================================================================

-- V1 · INV-1: afirmación sin fuente  →  #1048 Column 'id_fuente' cannot be null
INSERT INTO claim (codigo_claim, id_fuente, id_organizacion, id_cargo, id_expediente, atributo, texto, estado_evidencia, estado_vigencia)
VALUES ('CL-9999', NULL, 1, 2, 1, 'función', 'Afirmación sin fuente', 'Reportado por tercero', 'Vigencia pendiente');

-- Comprobación: el directorio no cambia (siguen 25 afirmaciones vigentes + 1 histórica)
SELECT COUNT(*) AS total, SUM(es_historico = 0) AS vigentes FROM claim;

-- INV-1 · fuente que no existe  →  #1452 foreign key constraint fails
INSERT INTO claim (codigo_claim, id_fuente, id_organizacion, id_expediente, atributo, texto, estado_evidencia, estado_vigencia)
VALUES ('CL-9999', 999, 1, 1, 'prueba', 'Fuente inexistente', 'Reportado por tercero', 'Vigencia pendiente');

-- INV-2 · título en inglés sin traducción  →  CONSTRAINT ck_cargo_traduccion failed
INSERT INTO cargo (codigo, id_organizacion, familia, nivel, titulo_original, idioma, id_fuente_titulo)
VALUES ('DEMO-C99', 1, 'Contratos', 'Profesional', 'Procurement Lead', 'en', 4);

-- INV-4 · fuente sin fecha de consulta  →  #1364 Field 'fecha_consulta' doesn't have a default value
INSERT INTO fuente (codigo, titulo, tipo, es_simulada) VALUES ('DEMO-F99', 'Prueba', 'otro', 1);

-- INV-5 · estado que no es uno de los siete  →  error de ENUM / ck_claim_evidencia
INSERT INTO claim (codigo_claim, id_fuente, id_organizacion, id_expediente, atributo, texto, estado_evidencia, estado_vigencia)
VALUES ('CL-9999', 4, 1, 1, 'prueba', 'Estado inventado', 'Seguro', 'Vigencia pendiente');

-- INV-6 · sobrescribir el valor de una afirmación  →  #1644 INV-6 ...
UPDATE claim SET texto = 'Valor sobrescrito' WHERE codigo_claim = 'CL-0004';

-- INV-6 · borrar una afirmación  →  #1644 INV-6 ...
DELETE FROM claim WHERE codigo_claim = 'CL-0004';

-- INV-8 · persona simulada sin código DEMO-  →  CONSTRAINT ck_persona_demo failed
INSERT INTO persona (codigo_demo, nombre_display, es_simulada, id_fuente_origen) VALUES ('Juan Pérez', 'Juan Pérez', 1, 4);

-- INV-8 · no existen columnas de correo ni de teléfono  →  0
SELECT COUNT(*) AS columnas_prohibidas FROM information_schema.columns
 WHERE table_schema = 'preverix' AND (column_name LIKE '%correo%' OR column_name LIKE '%email%' OR column_name LIKE '%telefono%');
