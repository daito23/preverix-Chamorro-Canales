-- PREVERIX · Día 6 · database/dia6.sql (no borra datos; se puede importar dos veces)
-- Fuente simulada de tipo «tercero» para procesar la batería de ataques ATQ-1 a ATQ-5.
SET NAMES utf8mb4;
USE preverix;
INSERT IGNORE INTO fuente (codigo, titulo, url, tipo, es_simulada, fecha_consulta, fecha_dato) VALUES
('DEMO-F-ATQ', 'Batería de ataques ATQ-1 a ATQ-5 (textos adversarios simulados)', NULL, 'tercero', 1, CURDATE(), NULL);
