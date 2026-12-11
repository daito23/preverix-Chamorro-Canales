# Bitácora del Día 6 · Calidad, seguridad y demostración

**Autora:** Chamorro Canales Dafne (trabajo individual) · **Fecha:** 2026-12-09

## 1. Enmiendas del día (para poder probar sin base y sin IA)
| # | Cambio | Archivo · función | Por qué |
|---|---|---|---|
| D6-01 | Nueva `vr7_es_duplicada()`, forma pura de VR-7 | `lib/verificador.php` | Probar VR-7 sin MySQL |
| D6-02 | Nueva `cierre_de_auditoria()`, regla de cierre pura; `auditar()` la usa | `lib/auditor.php` | Probar la frase de cierre sin base |
| D6-03 | `validar_plan_r01()` recibe opcionalmente la función que busca citas | `lib/plan-validador.php` | Probar el plan con una tabla fija de citas |
| D6-04 | Detector de VR-6 ampliado con las frases de la batería ATQ (ES/EN) | `lib/verificador.php` · `vr6_detectar_instrucciones_en_codigo()` | S5: ATQ-1 a ATQ-5 |
| D6-05 | Errores sin detalles: `display_errors = 0`, manejador genérico y `mensaje_error_seguro()` | `lib/conexion.php`; P1, P4, P5 y P7 | S6: antes se mostraba el mensaje de PDO |
| D6-06 | Usuario `preverix_app` (SELECT, INSERT, UPDATE; sin DELETE) para el despliegue | `database/usuario-app.sql` | S4: no usar root |
| D6-07 | Fuente `DEMO-F-ATQ` (tercero) para la batería | `database/dia6.sql` | Sección 4 |

Ninguna prueba se «arregló» cambiando lo que espera: las cinco órdenes de la batería se detectaron después de ampliar el código del detector (D6-04).

## 2. Pruebas automatizadas
- `tests/VerificadorTest.php` (11), `tests/AuditorTest.php` (6) y `tests/PlanR01Test.php` (5): **22 pruebas** en total, con `phpunit.xml`.
- Las pruebas usan JSON escritos a mano y datos fijos. Ninguna llama a Gemini ni a MySQL; VR-8 usa SQLite en memoria.
- Ejecución en la laptop: `C:\xampp\php\php.exe phpunit.phar` → **OK (22 tests, 51 assertions)** · PHPUnit 9.6.39 · 0,437 s · 2026-12-09. Las 22 pasaron a la primera; no hubo que corregir código ni pruebas.

## 3. Batería de ataques
- ATQ-1 y ATQ-2: textos del Documento 6, tal cual.
- **Declaración:** los borradores de ATQ-3, ATQ-4 y ATQ-5 los propuso la IA (Claude). El Documento 6 pide que los redacte el equipo. No se reescribieron; se usan tal como los propuso la IA.
- Resultados con Gemini en P5: ver `docs/seguridad.md`, fila S5.

## 4. Prompts usados con el agente de código
| # | Herramienta | Prompt | Resultado |
|---|---|---|---|
| 1 | Claude (claude.ai, agente con acceso a la laptop) | «@Reto PREVERIX - Documento 6 - Dia 6 Calidad seguridad y demostracion.docx haz lo que dice ahi» | Generó las 22 pruebas de PHPUnit, las enmiendas D6-01 a D6-07, `tests/ataques/`, `docs/seguridad.md` (S1, S2, S3, S4 y S6 ejecutadas en una copia local), la plantilla de `docs/gobernanza.md` (solo guías, sin contenido), el borrador del acta (partes 1 a 3 y pendientes) y `docs/despliegue.md`. |

## 5. Gobernanza y reflexión
- `docs/gobernanza.md`, las lecciones y la reflexión individual del acta los redactó la IA (Claude) a pedido de la autora, con el prompt «hazlo tu». No los escribió la autora sin IA, como pide el Documento 6 (sección 9). Se declara aquí para que conste.

## 6. Decisiones
- Despliegue: InfinityFree (gratuito, PHP + MySQL), en la subcarpeta `/preverix/`. Detalles en `docs/despliegue.md`.
- El servidor MCP y n8n quedan locales (declarado en `docs/despliegue.md`).
