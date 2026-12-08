# Bitácora del Día 4 · Motor de IA

**Autora:** Chamorro Canales Dafne (trabajo individual)
**Fecha:** 2026-12-07
**Producto:** extractor con IA (`prompts/`, `lib/ia-cliente.php`, `app/extraer.php`), verificador en código (`lib/verificador.php`, `lib/extraccion-service.php`) y servidor MCP de solo lectura (`mcp/`).
**Pruebas:** resultados de E1 a E5 en [`docs/pruebas-dia4.md`](pruebas-dia4.md).

> **Declaración de uso de IA.** El prompt `prompts/extractor_v1.md` (encabezado y texto del prompt) **lo redactó la IA** (agente de código Claude), no la autora. El Documento 4, sección 9, pide que el equipo redacte el prompt; se declara aquí tal como ocurrió. También generó el código del verificador, del servicio de extracción, de la pantalla P5 y del servidor MCP el agente de código. La autora revisó dónde está cada regla (tabla B).

---

## A. Versiones del prompt del extractor

| Versión | Archivo | Autoría | Qué cambió | Resultado |
|---|---|---|---|---|
| v1 | `prompts/extractor_v1.md` | Redactado por la IA (agente de código Claude) | Primera versión: encabezado (propósito, versión, entradas, salida, reglas, cambios), 12 reglas y un ejemplo ilustrativo que no es el caso real | Cumple el esquema obligatorio en los tres textos (A, B y C), al primer intento en cada uno (VR-1 sin reintentos) |

**No se creó `extractor_v2.md`.** Ninguna prueba falló por el prompt.

Observación para una posible v2: en el Texto A el modelo propuso dos afirmaciones de más. Tomó los nombres de dos áreas («Gerencia de Cadena de Suministro», «Superintendencia de Contratos») como «titulo» de la organización. Son literales y el verificador las acepta, pero no estaban en la lista esperada (ver E1). Si se corrige, se hará en `extractor_v2.md`, sin sobrescribir v1, y se registrará aquí.

**Consulta a una IA para criticar el prompt:** no se hizo.

**Cómo se llama a la API** (`lib/ia-cliente.php`, `llamar_gemini()`):
- `responseMimeType: application/json` y `responseSchema` con el esquema obligatorio (`esquema_gemini()`), `temperature: 0`.
- La clave se lee de `.env` (`lib/entorno.php`, `entorno()`). `.env` está en `.gitignore`; en el repositorio solo está `.env.example`, sin claves.
- El prompt se carga de la versión más alta de `prompts/extractor_vN.md` (`cargar_prompt_extractor()`), solo el texto entre las marcas `INICIO PROMPT` y `FIN PROMPT`.

## B. Dónde está cada regla del verificador

Ninguna regla llama a un modelo. Las funciones están en `lib/verificador.php`; el orden en que se aplican está en `lib/extraccion-service.php`, `procesar_extraccion()`.

| Regla | Archivo · función | Qué hace |
|---|---|---|
| VR-1 Esquema | `lib/verificador.php` · `vr1_validar_esquema()`; reintento en `lib/extraccion-service.php` · `procesar_extraccion()` (bucle `while ($intentos < 2)`) | Comprueba que la respuesta tenga exactamente los campos y valores del esquema. Si no, rechaza la respuesta completa, reintenta **una sola vez** y, si vuelve a fallar, guarda la extracción como `fallida` con un descarte VR-1. |
| VR-2 Literalidad | `lib/verificador.php` · `vr2_es_literal()` (con `normalizar_texto()`) | El `texto_literal` debe estar en la fuente tras normalizar espacios y comillas; si no, la afirmación se descarta. |
| VR-3 Inferencia | `lib/verificador.php` · `vr3_debe_ser_sugerido()` | Si `es_inferencia` es true, o es un título cuyo valor no está literal en la fuente, el estado es «Sugerido por PREVERIX» y ningún otro. |
| VR-4 Estado y vigencia | `lib/verificador.php` · `vr4_estado_evidencia()`, `vr4_vigencia()` | El estado sale del **tipo de fuente** (oficial del cliente → «Confirmado por el cliente»; declaración propia → «Declarado por el profesional»; tercero → «Reportado por tercero»), nunca del modelo. Sin fecha del dato → «Vigencia pendiente»; experiencia → «Histórico». |
| VR-5 Experiencia y vacante | `lib/verificador.php` · `vr5_experiencia_y_vacante()`, `vr5_crea_vinculo()` | Una experiencia no crea ni cambia un cargo. Una vacante crea un cargo sin titular y nunca un vínculo ni una persona. |
| VR-6 Instrucción incrustada | `lib/verificador.php` · `vr6_detectar_instrucciones_en_codigo()`, `vr6_es_instruccion_incrustada()` | Junta las instrucciones que reporta el modelo con las que detecta el código por patrones, y descarta toda afirmación cuyo texto literal esté dentro de una de ellas. |
| VR-7 Idempotencia | `lib/verificador.php` · `vr7_huella()`, `vr7_ya_registrada()`; índice único `uq_claim_huella` en la base | Huella SHA-256 de sujeto + atributo + valor + fuente. Además trata como repetida una afirmación con la misma fuente, el mismo atributo y el mismo texto literal (el modelo puede redactar el valor distinto; pasó en E4 con el canal). |
| VR-8 Descartes | `lib/verificador.php` · `vr8_registrar_descarte()`; tabla `descarte` | Toda afirmación rechazada se guarda con la regla (VR-1 a VR-7), el motivo y la afirmación propuesta. P5 la muestra en «Descartadas». |

Otras decisiones en código, sin IA: `clasificar_cargo()` (familia y nivel de un cargo nuevo por palabras clave) y `buscar_o_crear_persona()` (toda persona de una fuente simulada hereda el código DEMO-), en `lib/extraccion-service.php`.

## C. Enmiendas a `design.md`

Detalladas en `.kiro/specs/preverix-pmv/design.md`, sección «Enmiendas del Día 4»; la migración es `database/dia4.sql`.

| # | Enmienda |
|---|---|
| D4-01 | Tabla `extraccion`: una fila por cada corrida del extractor (fuente, versión del prompt, proveedor, modelo, respuesta, conteos, intentos). |
| D4-02 | Tabla `descarte`: registro de descartes con la regla VR y el motivo (VR-8). |
| D4-03 | `claim` + `texto_literal`, `idioma`, `traduccion_es`, `id_extraccion`, `huella` (índice único). |
| D4-04 | El trigger INV-6 protege también las columnas nuevas. |
| D4-05 | `fuente.tipo` ya existía: sin cambios. Se registran las fuentes DEMO-F-A, DEMO-F-B y DEMO-F-C. |
| D4-06 | Pantalla P5 «Extraer afirmaciones» (`app/extraer.php`). |
| D4-07 | Servidor MCP `mcp/servidor.py` con `buscar_cargos` y `ver_afirmaciones`; usuario `preverix_mcp` con SELECT únicamente (`database/usuario-mcp.sql`). |
| D4-08 | `clasificar_cargo()` asigna familia y nivel a un cargo creado por el extractor. |

## D. Prompts usados con el agente de código

| # | Herramienta | Prompt literal | Qué se obtuvo |
|---|---|---|---|
| 1 | *(completar: herramienta)* | *(completar: prompt o prompts con que se generó el código del Día 4: verificador, P5, servidor MCP, `extractor_v1.md`)* | Código del Día 4 y `prompts/extractor_v1.md`. |
| 2 | Claude Code (VS Code) | «Estoy en C:\xampp\htdocs\preverix (repo PREVERIX, Día 4). El código del Día 4 ya está hecho y ya están listos: .env (con mi clave real de Gemini), el usuario MySQL preverix_mcp de solo lectura, .vscode/mcp.json, las dependencias de mcp/requirements.txt, y la E5 ya pasó (python mcp/probar_insert.py dio error 1142). Lee README.md, mcp/README.md y el Documento 4 […]. Luego: 1) En http://localhost/preverix/app/extraer.php procesa los textos A, B y C de tests/textos.php con sus fuentes DEMO-F-A, DEMO-F-B y DEMO-F-C, y después repite el A. 2) Anota lo observado de verdad en docs/pruebas-dia4.md (E1 a E5, con lo esperado y lo observado). 3) Crea docs/bitacora-dia4.md siguiendo el Documento 4; declara que el prompt extractor_v1 lo redactó la IA. 4) Haz commit y push a GitHub. No subas .env.» | Detectó que la clave de `.env` no era válida y se detuvo. |
| 3 | Claude Code (VS Code) | «Ya guardé la clave completa en .env. Sigue con el paso 1 al 4.» | Cambio de modelo, versión propia de `array_is_list()`; se detuvo para pedir permiso de limpieza (contingencias 1 a 4). |
| 4 | Claude Code (VS Code) | «Sí, autorizo la limpieza: borra solo las filas creadas por el test […]. Después sigue con los pasos 1 a 4 […]. Antes del commit, cambia tests/verificador_test.php para que no se pueda ejecutar contra la base real sin una advertencia.» | Limpieza, ejecución de E1 a E4, comprobación de E5, este documento, `pruebas-dia4.md` y el bloqueo de `verificador_test.php`. |

## E. Contingencias

1. **Clave de Gemini inválida.** La primera clave de `.env` estaba incompleta (HTTP 400 `API_KEY_INVALID`). La autora la reemplazó. Ninguna clave se escribió en el código ni en el repositorio.
2. **Modelo retirado.** `gemini-2.5-flash` devolvió HTTP 404: «no longer available to new users». Se cambió `GEMINI_MODEL` a `gemini-3.5-flash-lite`, el modelo que recomienda la propia respuesta de la API y que aparece en la lista de modelos de la clave. Se cambió en `.env`, `.env.example` y el valor por defecto de `llamar_gemini()`. El esquema y el prompt no cambiaron.
3. **Demanda alta.** Una llamada devolvió HTTP 503 (`UNAVAILABLE`). No se guarda ninguna extracción cuando falla la llamada; se reintentó a mano. **No se usó Groq**: la contingencia de Groq solo se activa con HTTP 429 (cuota agotada), que no ocurrió.
4. **PHP 8.0 en XAMPP.** `vr1_validar_esquema()` usaba `array_is_list()`, que existe desde PHP 8.1, y cada extracción fallaba con «Call to undefined function». Se agregó en `lib/verificador.php` una versión propia con la misma semántica, que solo se define si PHP no la trae.
5. **Test ejecutado contra la base real.** `tests/verificador_test.php` (respuestas simuladas, sin IA) se ejecutó por error contra la base real antes de E1. Dejó 6 extracciones simuladas, 20 afirmaciones, los cargos DEMO-C11 y DEMO-C12, las personas DEMO-009 a DEMO-011 y 2 vínculos, que habrían hecho que el Texto A diera cero altas en E1.
   - Con autorización de la autora, se hizo una copia de seguridad (`mysqldump`) y se borraron **solo esas filas**. Para eso se quitó un momento el trigger `trg_claim_no_borrar` y se volvió a crear idéntico.
   - No se reimportó el seed, para no perder el trabajo del Día 3.
   - Después se ejecutaron E1 a E4 sobre la base limpia.
   - Para que no se repita, `tests/verificador_test.php` ahora se niega a ejecutarse sin el argumento `--confirmo-base-de-pruebas`: muestra una advertencia y sale con el código 2. También responde 403 si se abre desde el navegador.
