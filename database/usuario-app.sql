-- =====================================================================
-- PREVERIX · Día 6 · Usuario de la APLICACIÓN para el despliegue (S4). Nunca root.
-- Permisos mínimos: leer, insertar y actualizar en la base preverix.
--   - Sin DELETE: las afirmaciones no se borran (INV-6).
--   - Sin DROP, ALTER, GRANT ni acceso a otras bases.
-- ANTES DE EJECUTAR: cambie CAMBIE_ESTA_CLAVE y use la misma clave en app/config.php
-- (db_user = 'preverix_app'). La clave real no se sube al repositorio.
-- =====================================================================
CREATE USER IF NOT EXISTS 'preverix_app'@'localhost' IDENTIFIED BY 'CAMBIE_ESTA_CLAVE';
CREATE USER IF NOT EXISTS 'preverix_app'@'127.0.0.1' IDENTIFIED BY 'CAMBIE_ESTA_CLAVE';
GRANT SELECT, INSERT, UPDATE ON preverix.* TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON preverix.* TO 'preverix_app'@'127.0.0.1';
FLUSH PRIVILEGES;
SHOW GRANTS FOR 'preverix_app'@'localhost';
