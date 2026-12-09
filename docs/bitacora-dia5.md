# Bitácora del Día 5 · Agentes y orquestación

**Autora:** Chamorro Canales Dafne (trabajo individual) · **Fecha:** 2026-12-08

## 1. Ruta elegida: B (agente en Visual Studio Code)
El servidor MCP de solo lectura del Día 4 ya funcionaba (E5 pasó con el usuario `preverix_mcp`), así que se le agregaron `ver_vacios` y `ver_expediente` y el agente es el chat de Copilot de VS Code. El plan llega a la aplicación pegando su JSON en la pantalla P7 «Importar plan». Así ninguna escritura depende del modelo: el agente solo tiene herramientas de lectura, y el JSON se valida en código antes de mostrarse.

## 2. Versiones del prompt del agente
| Versión | Archivo | Qué cambió |
|---|---|---|
| v1 | `prompts/estratega_v1.md` | Primera versión: las 4 herramientas, las 7 reglas de la sección 4.3 y el esquema obligatorio del plan R01. |

**Declaración:** el borrador de `estratega_v1.md` lo redactó la IA (Claude), igual que `extractor_v1` en el Día 4. El Documento 5 pide que lo redacte el equipo. El mismo texto está en `.github/copilot-instructions.md` para que Copilot lo cargue en cada chat del repositorio.

## 3. Dónde está cada regla
| Regla | Archivo · función |
|---|---|
| Cinco estados de celda | `lib/auditor.php` · `estado_de_celda()` (y la misma regla en `mcp/servidor.py` · `estado_de_celda()` para `ver_vacios`) |
| Motivo y tarea correctiva por vacío (con consultas del D0) | `lib/auditor.php` · `tarea_correctiva()` y `CONSULTAS_D0` |
| Frase de cierre textual | `lib/auditor.php` · constante `FRASE_CIERRE`, usada en `auditar()` |
| Simulación de cobertura total (A2) | `lib/auditor.php` · `auditar(true)`; no modifica la base |
| Validación del plan R01 | `lib/plan-validador.php` · `validar_plan_r01()` y `buscar_cita()` |
| Guardar el plan aceptado (pasos `pendiente`) | `lib/plan-validador.php` · `guardar_plan_aceptado()` |
| Herramientas de solo lectura | `mcp/servidor.py` · `buscar_cargos()`, `ver_afirmaciones()`, `ver_vacios()`, `ver_expediente()`; `consultar()` solo ejecuta SELECT |
| Informe de n8n ≤ 1000 caracteres, guardado como dato | `app/api/informe.php` |

## 4. Enmiendas a design.md
D5-01 a D5-05 (ver `.kiro/specs/preverix-pmv/design.md`, «Enmiendas del Día 5»): tablas `plan_r01`, `plan_paso` e `informe` (`database/dia5.sql`); auditor y mapa (P6); Ruta B con P7 «Importar plan»; reporte imprimible.

## 5. Decisiones sobre n8n
- Flujo `n8n/flujo_auditoria.json` con los 5 nodos (disparador manual, HTTP a `app/api/auditoria.php`, IF `total_vacios > 0`, HTTP a la API de Gemini, HTTP POST a `app/api/informe.php`) y una rama «Sin vacíos detectados».
- La clave de Gemini va en una credencial *Header Auth* de n8n (`x-goog-api-key`), no en el JSON exportado.
- Instalación de n8n usada y cómo alcanzó XAMPP: _(completar: local con `localhost`, Docker con `host.docker.internal`, o nube con ngrok)_.

## 6. Prompts usados con el agente de código
| # | Herramienta | Prompt | Resultado |
|---|---|---|---|
| 1 | Claude (claude.ai, agente con acceso a la laptop) | «@Reto PREVERIX - Documento 5 - Dia 5 Agentes y orquestacion.docx que se hace hoy, halo todod» | Generó `lib/auditor.php`, `app/auditoria.php`, `app/api/auditoria.php`, `app/api/informe.php`, `lib/plan-validador.php`, `app/plan.php`, `app/reporte.php`, `database/dia5.sql`, `ver_vacios` y `ver_expediente` en `mcp/servidor.py`, `prompts/estratega_v1.md`, `.github/copilot-instructions.md`, `n8n/flujo_auditoria.json` y estos documentos. Probó el auditor, los endpoints y cinco planes alterados contra una base local. |

## 7. Contingencias
- _(completar si hubo alguna: por ejemplo, ngrok para n8n o un cambio de modelo de Gemini)._
