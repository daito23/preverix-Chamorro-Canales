# Despliegue · Día 6

| Campo | Valor |
|---|---|
| Dirección pública | https://chamorro-canales-dafne.infinityfreeapp.com/preverix/app/ |
| Opción elegida | Opción 1: hosting gratuito InfinityFree (cuenta `if0_43374466`). PREVERIX va en la subcarpeta `htdocs/preverix/`; la raíz del dominio es otro proyecto de la autora. |
| Base de datos | `if0_43374466_preverix` en `sql211.infinityfree.com`, importada con `database/despliegue-hosting.sql` (schema, seed, dia4, dia5 y dia6 con los datos DEMO). |
| Usuario de la base | `if0_43374466`: usuario propio del hosting, **no root**, limitado a sus bases. |
| Claves | `app/config.php` existe solo en el hosting y no está en el repositorio. No se subió `.env`. |
| Protección de archivos | `.htaccess` en la raíz de PREVERIX (bloquea archivos ocultos, `.sql`, `.md` y `.json`) y en `lib/`, `database/`, `tests/`, `mcp/`, `prompts/` y `n8n/` (`Require all denied`). |
| Componentes locales | El extractor con Gemini (P5), el servidor MCP (`mcp/servidor.py`), el agente de VS Code y el flujo de n8n se ejecutan en la laptop contra la base local. |

## Pasos seguidos
1. En el panel de InfinityFree: **MySQL Databases → Create Database** `preverix`, que quedó como `if0_43374466_preverix`.
2. phpMyAdmin del hosting → **Importar** `database/despliegue-hosting.sql`, en dos intentos (ver Problemas). El segundo terminó con «Importación ejecutada exitosamente, 60 consultas ejecutadas».
3. Subida por FTP (`curl -T --ftp-create-dirs` contra `ftpupload.net:21`) a `htdocs/preverix/` de `app/` (con `api/` y `assets/`), `lib/`, el `.htaccess` de la raíz, `lib/.htaccess` y `prompts/` (con su `.htaccess`). No se subieron `.env`, `.git`, `database/`, `tests/`, `mcp/`, `n8n/`, `docs/`, `phpunit.phar` ni el `app/config.php` local. El resto de `htdocs/` (el otro proyecto) no se tocó. Última subida (2026-12-09, hacia las 23:27): 26 archivos sin errores; se comprobó con el listado FTP que los tamaños coinciden con los locales.
4. Creación de `htdocs/preverix/app/config.php` en el hosting (subido desde un archivo temporal fuera del repositorio) con `db_host` `sql211.infinityfree.com`, `db_name` `if0_43374466_preverix` y el usuario `if0_43374466`. La contraseña no aparece en el repositorio.
5. Comprobación en el navegador (2026-12-09): `directorio.php` muestra los cargos DEMO (p. ej. DEMO-C03 con CL-0006 y CL-0007), `auditoria.php` muestra el mapa familia × nivel con 3 vacíos y `reporte.php` genera el Reporte R01 del expediente. `/preverix/` redirige a la aplicación y `/preverix/lib/conexion.php` devuelve 403 (página de error de InfinityFree).

## Problemas encontrados
- **TRIGGER denegado:** el primer import falló con `#1142 - TRIGGER comando denegado a usuario 'if0_43374466'`; el hosting gratuito no permite crear triggers. Se generó `database/despliegue-hosting.sql` sin los dos triggers de INV-6. En el hosting, INV-6 lo siguen haciendo cumplir la aplicación (`corregir_claim()`, que solo inserta versiones nuevas) y el índice único `uq_claim_activa`. En XAMPP los triggers siguen activos.
- **Base del hosting con otro nombre:** se quitaron `CREATE DATABASE`, `DROP DATABASE` y `USE` del archivo de despliegue, que además borra y recrea las tablas para poder importarse más de una vez.
- **Ya había una subida previa:** `htdocs/preverix/` ya existía con `app/`, `lib/` y un `config.php` de un intento anterior; se sobrescribieron con la versión actual.
- **Redirección de la raíz:** el `.htaccess` tenía `RedirectMatch ^/$ /app/`, que solo sirve en la raíz del dominio. Dentro de la subcarpeta nunca coincidía, así que se cambió a `^/preverix/?$ → /preverix/app/`.
- **Protección anti-bots de InfinityFree:** las peticiones con `curl` reciben una página de comprobación en JavaScript (`aes.js`) en vez de PHP, así que la verificación se hizo con un navegador real.
- **Extracción con Gemini:** no se configura en el hosting (no se sube `.env`); el extractor P5 se sigue usando en la laptop.
- **Credenciales FTP fuera del historial:** usuario y contraseña se pasaron a `curl` con un archivo `--netrc-file` temporal fuera del repositorio, que se borró al terminar junto con el `config.php` temporal.
- **`extraer.php` mostraba «El servicio no está disponible»:** en la primera subida faltaba `prompts/`, y `cargar_prompt_extractor()` lanza una excepción si no encuentra `prompts/extractor_v*.md`. Se subió `prompts/` (con `.htaccess` `Require all denied`); la página carga y `/preverix/prompts/extractor_v1.md` devuelve 403. Extraer con Gemini en el hosting seguirá fallando porque no hay `.env` con la clave.
