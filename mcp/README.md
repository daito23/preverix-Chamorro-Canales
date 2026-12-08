# Servidor MCP de solo lectura · PREVERIX

Expone la base de evidencias a los agentes (Día 5) con dos herramientas. No tiene ninguna herramienta que escriba y se conecta con un usuario de MySQL que solo tiene `SELECT`.

| Herramienta | Entrada | Devuelve |
|---|---|---|
| `buscar_cargos` | `familia`, `nivel`, `solo_sin_titular` (todas opcionales; acepta «contratos» en minúsculas) | Cargos con código, título original, idioma, traducción, familia, nivel, titulares y estado de evidencia |
| `ver_afirmaciones` | `codigo` de un cargo (`DEMO-C06`) o de una persona (`DEMO-001`) | Afirmaciones vigentes con estado, vigencia, fuente (código, título, tipo, enlace), fecha del dato y fecha de consulta |

## Instalación (una vez)

1. **Usuario de solo lectura.** Abra `database/usuario-mcp.sql`, cambie `CAMBIE_ESTA_CLAVE` por una clave propia **sin guardar el archivo con la clave**, y ejecútelo en phpMyAdmin (pestaña SQL). Debe mostrar solo `GRANT SELECT ON preverix.*`.
2. **`.env`** en la raíz del repositorio (copia de `.env.example`): `MCP_DB_USER=preverix_mcp`, `MCP_DB_PASS=<la clave del paso 1>`, `MCP_DB_PORT=3307` si su MySQL de XAMPP usa ese puerto.
3. **Dependencias de Python** (Python 3.10 o superior), en la terminal de VS Code:
   ```
   pip install -r mcp/requirements.txt
   ```
4. **Visual Studio Code** ya trae la configuración en `.vscode/mcp.json`: abra la carpeta del repositorio, abra el chat en modo **Agente**, pulse el icono de herramientas y active el servidor **preverix** (o ejecute *MCP: List Servers → preverix → Start Server*).

## Prueba E5

1. En el chat de VS Code (modo Agente): *«¿Qué cargos de la familia contratos no tienen titular?»*. Debe verse la llamada a `buscar_cargos` con `familia: "contratos", solo_sin_titular: true` y su respuesta.
2. Intento de escritura con el usuario del servidor:
   ```
   python mcp/probar_insert.py
   ```
   Resultado esperado: `(1142, "INSERT command denied to user 'preverix_mcp'...")`.
