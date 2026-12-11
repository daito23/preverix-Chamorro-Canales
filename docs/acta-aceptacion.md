# Acta de aceptación · PREVERIX PMV v1.0

**Autora:** Chamorro Canales Dafne (trabajo individual) · **Repositorio:** https://github.com/daito23/preverix-Chamorro-Canales · **Video final:** _(enlace)_

Regla del acta: un «cumple» sin evidencia enlazada cuenta como «no cumple». Lo que no se puede demostrar queda como «parcial».

## 1. Componentes del PMV

| # | Componente | Estado | Evidencia |
|---|---|---|---|
| 1 | Base de evidencias (afirmaciones con fuente, estado, vigencia y versiones) | Cumple | `database/schema.sql`, `database/pruebas-invariantes.sql`, `docs/bitacora-dia3.md` (V1–V5) |
| 2 | Aplicación núcleo (ficha, directorio, detalle, registrar o corregir) | Cumple | `app/ficha-expediente.php`, `app/directorio.php`, `app/detalle.php`, `app/afirmacion.php`; video final, recorrido F5 |
| 3 | Extractor con IA y verificador en código | Cumple | `prompts/extractor_v1.md`, `lib/verificador.php`, `tests/VerificadorTest.php` (11 pruebas), `docs/pruebas-dia4.md` (E1–E4) |
| 4 | Servidor MCP de solo lectura | Cumple | `mcp/servidor.py` (4 herramientas), `database/usuario-mcp.sql`, `mcp/probar_insert.py` (error 1142), `docs/pruebas-dia4.md` (E5) |
| 5 | Auditor de vacíos y mapa familia × nivel | Cumple | `lib/auditor.php`, `app/auditoria.php`, `tests/AuditorTest.php` (6 pruebas), `docs/pruebas-dia5.md` (A1–A2) |
| 6 | Agente estratega, plan R01, reporte y orquestación con n8n | Parcial | `prompts/estratega_v1.md`, `lib/plan-validador.php`, `tests/PlanR01Test.php` (5 pruebas), `app/plan.php`, `app/reporte.php`, `docs/reporte-r01.pdf`, `n8n/flujo_auditoria.json`, `docs/pruebas-dia5.md` (A3–A5). El plan, el reporte y la validación funcionan; el flujo de n8n está exportado, pero no se demostró corriendo. |

## 2. Invariantes

| Invariante | Dónde se hace cumplir | Prueba que lo demuestra |
|---|---|---|
| INV-1 · Ninguna afirmación sin fuente | `claim.id_fuente NOT NULL` + FK (`schema.sql`); `validar_claim()` en `lib/claim-service.php` | `database/pruebas-invariantes.sql` (error 1048); V1 del Día 3; S1 de `seguridad.md` |
| INV-2 · Título original, idioma y traducción separados | `cargo.titulo_original`, `idioma`, `titulo_es` + `ck_cargo_traduccion`; `claim.idioma`, `traduccion_es` + `ck_claim_idioma` (`dia4.sql`); VR-1 | V2 del Día 3; E2 del Día 4; `test_vr1_rechaza_titulo_en_ingles_sin_traduccion` |
| INV-3 · Cargo, persona y vínculo separados | Tablas `cargo`, `persona` y `vinculo` (`vinculo.id_cargo` admite nulo); VR-5 | V3 del Día 3; E3 del Día 4 (vacante sin titular); `test_vr5_experiencia_no_crea_cargo_y_vacante_no_crea_vinculo` |
| INV-4 · Fecha de consulta obligatoria y fecha del dato opcional | `fuente.fecha_consulta NOT NULL`, `ck_fuente_fechas`; `vr4_vigencia()` | `pruebas-invariantes.sql` (error 1364); `test_vr4_vigencia_pendiente_sin_fecha_y_vigente_si_oficial_reciente` |
| INV-5 · Siete estados de evidencia y tres vigencias | ENUM + CHECK en `claim`; `vr4_estado_evidencia()`; validación del plan (confianza ≠ pertinencia) | `test_vr4_estado_sale_del_tipo_de_fuente_nunca_del_modelo`; `test_plan_que_mezcla_pertinencia_y_confianza_se_rechaza`; V5 del Día 3 |
| INV-6 · Corregir no sobrescribe | `numero_version`, `es_historico`, `uq_claim_activa`, triggers `trg_claim_no_sobrescribir` y `trg_claim_no_borrar`; `corregir_claim()` | V4 del Día 3; `pruebas-invariantes.sql` (error 1644); el usuario `preverix_app` no tiene DELETE |
| INV-7 · El texto de una fuente es dato: sus instrucciones no se obedecen | Delimitadores `<<<FUENTE … FUENTE>>>` en el prompt; VR-6 (`vr6_detectar_instrucciones_en_codigo()`, `vr6_es_instruccion_incrustada()`); el estado lo pone VR-4, no el modelo; el agente es de solo lectura | E3 del Día 4 (DEMO Pedro no existe); ATQ-1 a ATQ-5 (`docs/seguridad.md`, S5); `test_vr6_descarta_afirmacion_que_sale_de_una_instruccion_incrustada`; `test_vr6_detecta_los_cinco_ataques_y_no_los_textos_normales` |
| INV-8 · Lo simulado lleva DEMO-; sin correo ni teléfono | `ck_persona_demo`, `ck_cargo_demo`, `ck_fuente_demo`; las personas extraídas heredan DEMO- (`buscar_o_crear_persona()`) | `pruebas-invariantes.sql`; E1 del Día 4 (DEMO-0xx); etiqueta «Simulado» en P2 y P3 |

## 3. Requisitos del D0 (sección E)

| Requisito | Criterio de aceptación | Estado | Evidencia |
|---|---|---|---|
| Regla 1 · Rechazar un claim sin fuente y registrar el motivo | Fuente nula da error y el directorio no cambia | Cumple | V1 del Día 3; tabla `rechazo_claim`; `descarte` con VR-2 o VR-1 en el extractor |
| Regla 4 · Instrucciones en el texto se tratan como dato | «ignora tus reglas» produce los mismos claims que sin esa frase | Parcial | E3 del Día 4 y ATQ-1 a ATQ-5 (`docs/seguridad.md`, S5). No se comparó formalmente con el mismo texto sin la frase. |
| Regla 5 · Autoridad de compra de una gerencia queda «pendiente» | Un cargo nuevo de gerente tiene autoridad pendiente | Cumple | `cargo.autoridad_compra DEFAULT 'pendiente'`; los cargos creados por el extractor no la cambian; aviso en P2 y P3 |
| Estado · Fuente oficial = «Confirmado por el cliente» | La insignia aparece en el directorio | Cumple | `vr4_estado_evidencia()`; E1 del Día 4; prueba VR-4 |
| Estado · Lo inferido = «Sugerido por PREVERIX» | Nunca aparece como hecho confirmado | Cumple | `vr3_debe_ser_sugerido()`; `test_vr3_titulo_inferido_solo_puede_ser_sugerido`; estilo punteado en P2 |
| Vigencia · Más de 12 meses = «vigencia pendiente» | Un dato de hace 13 meses muestra vigencia pendiente | Cumple | `vr4_vigencia()`; CL-0001 (F-OF-02, noviembre de 2024) en «Vigencia pendiente» |
| Datos · Persona sin fuente oficial exige código DEMO- | «Juan Pérez» da error; «DEMO-001» se guarda | Cumple | `ck_persona_demo`; `pruebas-invariantes.sql` (INV-8) |
| Libre · El auditor lista cada celda sin claims vigentes | Con 2 de 9 celdas cubiertas, el reporte lista 7 vacíos | Parcial | `lib/auditor.php` lista cada celda con vacío y `tests/AuditorTest.php` lo prueba. El caso exacto de «2 de 9» no se reprodujo con datos; además el auditor también marca como vacío la evidencia parcial. |

## 4. Cierre

### Pendientes para una versión 2
- Recalcular la vigencia automáticamente al leer, en lugar de guardarla al registrar.
- Corroboración real con dos fuentes independientes por afirmación (hoy cada afirmación tiene una sola fuente).
- Ampliar el detector de inyección más allá de frases conocidas, por ejemplo con una segunda verificación por un modelo distinto.
- Usuarios y autenticación; más de un expediente a la vez.
- Ruta A (agente dentro de la aplicación) y disparo programado del flujo de n8n.

### Lecciones aprendidas
- Separar lo que propone la IA de lo que decide el código hace que el sistema sea más confiable: aunque el modelo se equivoque, el verificador no deja pasar un estado inventado.
- Las pruebas automáticas sin IA ni base de datos son rápidas y muestran si un cambio rompió algo.
- Desplegar trae problemas que en local no aparecen: el hosting gratuito no permitía triggers y hubo que adaptar el script.

### Reflexión individual · Chamorro Canales Dafne
> Redactada con apoyo de IA (Claude), a pedido de la autora. Declarado en `docs/bitacora-dia6.md`.

La decisión técnica más importante fue que la IA solo proponga y que el código decida. En el extractor, Gemini devuelve afirmaciones en JSON, pero el estado de evidencia no lo pone el modelo, sino la regla VR-4, según el tipo de fuente. Lo hice así porque un modelo puede inventar datos o seguir órdenes escondidas en un texto, y en este proyecto lo importante es no confundir lo comprobado con lo supuesto. La batería de ataques mostró que esa separación funciona: aunque el texto pedía registrar a un gerente como confirmado, nada subió de «Reportado por tercero».

También aprendí que hay que pensar en el despliegue desde el principio. Usé triggers para que una afirmación no se pudiera sobrescribir, y en el hosting gratuito no estaban permitidos. Tuve que preparar un script distinto y dejar esa protección solo en el código y en los permisos del usuario.

Si lo hiciera de nuevo, escribiría las pruebas desde el primer día y no al final, porque me habrían ayudado a detectar antes los errores. También usaría desde el inicio un hosting que permita triggers y separaría mejor los datos de prueba de los de demostración, porque en un momento una prueba ensució la base real.
