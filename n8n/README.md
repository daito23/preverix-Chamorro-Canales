# Flujo de n8n · auditoría de vacíos

`flujo_auditoria.json` (exportado **sin credenciales**):

| N.° | Nodo | Qué hace |
|---|---|---|
| 1 | Disparador manual | Inicia la auditoría (para la demostración basta el disparo manual). |
| 2 | HTTP Request GET `app/api/auditoria.php` | Trae el JSON del auditor (código, sin IA). |
| 3 | IF `total_vacios > 0` | Si hay vacíos sigue; si no, termina en «Sin vacíos detectados». |
| 4 | HTTP Request a la API de Gemini | Resume los vacíos en cinco líneas; recibe solo el JSON del auditor. |
| 5 | HTTP Request POST `app/api/informe.php` | Guarda el resumen (≤ 1000 caracteres, como dato) en la tabla `informe`. |

No envía correos ni mensajes a nadie.

## Importar y ejecutar
1. En n8n: menú **⋯ → Import from File** y elija `n8n/flujo_auditoria.json`.
2. Abra el nodo **4 · Gemini resume los vacíos** → *Credential* → **Create new**: tipo *Header Auth*, `Name: x-goog-api-key`, `Value: <su clave de Gemini>`. La clave queda en n8n, no en el archivo.
3. Si n8n corre en Docker, cambie `localhost` por `host.docker.internal` en los nodos 2 y 5. Si corre en la nube, exponga XAMPP con `ngrok http 80` y use esa URL (declárelo en la bitácora).
4. Pulse **Execute workflow**. El informe aparece en la aplicación, pantalla **P6 · Auditor y mapa**, sección «Informes guardados por n8n».
5. Si vuelve a exportar el flujo, revise que el JSON no tenga la clave antes del commit.
