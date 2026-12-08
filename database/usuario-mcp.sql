-- =====================================================================
-- PREVERIX · Día 4 · Usuario de la base para el servidor MCP
-- Solo SELECT sobre la base preverix. Nunca root.
--
-- ANTES DE EJECUTAR: reemplace CAMBIE_ESTA_CLAVE por una clave propia y
-- escriba la misma en .env (MCP_DB_PASS). La clave real NO se sube.
-- Se crea para 'localhost' y '127.0.0.1' porque XAMPP puede resolver
-- la conexión TCP local de cualquiera de las dos formas.
-- =====================================================================

CREATE USER IF NOT EXISTS 'preverix_mcp'@'localhost' IDENTIFIED BY 'CAMBIE_ESTA_CLAVE';
CREATE USER IF NOT EXISTS 'preverix_mcp'@'127.0.0.1' IDENTIFIED BY 'CAMBIE_ESTA_CLAVE';

GRANT SELECT ON preverix.* TO 'preverix_mcp'@'localhost';
GRANT SELECT ON preverix.* TO 'preverix_mcp'@'127.0.0.1';
FLUSH PRIVILEGES;

-- Comprobación: debe mostrar solo «GRANT SELECT ON `preverix`.*»
SHOW GRANTS FOR 'preverix_mcp'@'localhost';
