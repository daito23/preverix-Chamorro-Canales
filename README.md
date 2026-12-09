# PREVERIX — Especificación del PMV

**Autora:** Chamorro Canales Dafne (trabajo individual)
**Curso:** Inteligencia Artificial — VI ciclo — Universidad Nacional de Cañete — 2026-II

## Descripción

PREVERIX es un motor de inteligencia comercial B2B para el ejecutivo comercial de un fabricante de FRP / PRFV.
Ayuda a saber qué área de Minera Las Bambas usa, especifica o compra rejillas, plataformas y tuberías, y por dónde registrarse.
Cada cargo y canal se guarda como una afirmación con fuente oficial, estado de evidencia y fecha.
Un auditor revisa la matriz familia × nivel y señala las celdas críticas vacías o pendientes.
Un agente estratega propone el plan R01 hacia la primera cotización por la vía oficial y lo exporta en PDF.

## Documentos del repositorio

| Documento | Enlace |
|---|---|
| D0 — Documento inicial del reto | [docs/D0.pdf](docs/D0.pdf) |
| Steering — Producto | [.kiro/steering/product.md](.kiro/steering/product.md) |
| Steering — Reglas PREVERIX | [.kiro/steering/reglas-preverix.md](.kiro/steering/reglas-preverix.md) |
| Steering — Estructura | [.kiro/steering/structure.md](.kiro/steering/structure.md) |
| Steering — Tecnología | [.kiro/steering/tech.md](.kiro/steering/tech.md) |
| Requisitos | [.kiro/specs/preverix-pmv/requirements.md](.kiro/specs/preverix-pmv/requirements.md) |
| Diseño | [.kiro/specs/preverix-pmv/design.md](.kiro/specs/preverix-pmv/design.md) |
| Tareas | [.kiro/specs/preverix-pmv/tasks.md](.kiro/specs/preverix-pmv/tasks.md) |
| ADR-001 — Modelo de evidencias | [docs/adr/ADR-001-modelo-de-evidencias.md](docs/adr/ADR-001-modelo-de-evidencias.md) |
| ADR-002 — Agente MCP de solo lectura | [docs/adr/ADR-002-agente-mcp-solo-lectura.md](docs/adr/ADR-002-agente-mcp-solo-lectura.md) |
| Validación | [docs/validacion.md](docs/validacion.md) |
| Bitácora del Día 3 | [docs/bitacora-dia3.md](docs/bitacora-dia3.md) |
| Prompt del extractor v1 | [prompts/extractor_v1.md](prompts/extractor_v1.md) |
| Pruebas del Día 4 (E1 a E5) | [docs/pruebas-dia4.md](docs/pruebas-dia4.md) |
| Bitácora del Día 4 | [docs/bitacora-dia4.md](docs/bitacora-dia4.md) |
| Servidor MCP de solo lectura | [mcp/README.md](mcp/README.md) |

**Stack:** PHP y MySQL sobre XAMPP (HTML, CSS y JavaScript sin frameworks) · API de Gemini con salida JSON estructurada · servidor MCP en Python de solo lectura · n8n para la orquestación · GitHub y diagramas Mermaid.


## Instalación (Día 3 · base de evidencias y aplicación núcleo)

Requisitos: XAMPP con Apache y MySQL/MariaDB encendidos.

1. **Clonar el repositorio dentro de `htdocs`:**
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/daito23/preverix-Chamorro-Canales.git
   ```
2. **Importar los dos archivos SQL, en este orden** (phpMyAdmin → Importar, o consola):
   ```
   C:\xampp\mysql\bin\mysql -u root < database\schema.sql
   C:\xampp\mysql\bin\mysql -u root < database\seed.sql
   ```
   `schema.sql` crea (o vuelve a crear) la base `preverix`. Para volver a los datos iniciales, importe otra vez ambos archivos.
3. **Copiar la configuración:** copie `app/config.example.php` como `app/config.php` y escriba su usuario y contraseña de MySQL. `app/config.php` está en `.gitignore` y no se sube.
4. **Abrir la aplicación:** http://localhost/preverix-Chamorro-Canales/app/

| Pantalla | Dirección |
|---|---|
| P1 · Ficha de expediente | `app/ficha-expediente.php` |
| P2 · Directorio | `app/directorio.php` |
| P3 · Detalle con evidencia | `app/detalle.php?tipo=cargo&id=3` |
| P4 · Registrar o corregir afirmación | `app/afirmacion.php` |

Las pruebas directas de los invariantes en phpMyAdmin están en [`database/pruebas-invariantes.sql`](database/pruebas-invariantes.sql).

**Datos:** la organización (Minera Las Bambas S.A.) y sus tres fuentes oficiales son reales. Todo cargo, persona o fuente con código `DEMO-` es simulado y se muestra con la etiqueta «Simulado». No hay personas reales en la base.


## Día 5 · Agentes y orquestación (Ruta B)

1. **Migración** (no borra datos): importe `database/dia5.sql` en phpMyAdmin.
2. **Auditor y mapa:** `app/auditoria.php` (P6). JSON para n8n: `app/api/auditoria.php`.
3. **Agente estratega:** chat de Copilot en VS Code con el servidor MCP `preverix` (cuatro herramientas de solo lectura). Las reglas están en `prompts/estratega_v1.md` y Copilot las carga desde `.github/copilot-instructions.md`. Después de cambiar `mcp/servidor.py`, reinicie el servidor (*MCP: List Servers → preverix → Restart*).
4. **Plan R01:** pegue el JSON del agente en `app/plan.php` (P7), valídelo y pulse *Aceptar plan*.
5. **Reporte:** `app/reporte.php` → Imprimir → Guardar como PDF en `docs/reporte-r01.pdf`.
6. **n8n:** importe `n8n/flujo_auditoria.json` (ver [`n8n/README.md`](n8n/README.md)).

| Regla | Archivo · función |
|---|---|
| Estado de cada celda (5 estados) | `lib/auditor.php` · `estado_de_celda()` |
| Motivo y tarea correctiva | `lib/auditor.php` · `tarea_correctiva()` |
| Frase de cierre | `lib/auditor.php` · `FRASE_CIERRE` y `auditar()` |
| Validación del plan R01 | `lib/plan-validador.php` · `validar_plan_r01()` |
| Guardar plan aceptado | `lib/plan-validador.php` · `guardar_plan_aceptado()` |
| Informe de n8n (≤ 1000, como dato) | `app/api/informe.php` |

## Día 6 · Calidad, seguridad y demostración

- **Pruebas (PHPUnit 9.6):** descargue `phpunit.phar` en la raíz (`curl -L -o phpunit.phar https://phar.phpunit.de/phpunit-9.6.phar`) y ejecute `C:\xampp\php\php.exe phpunit.phar`. Son 22 pruebas en `tests/VerificadorTest.php`, `tests/AuditorTest.php` y `tests/PlanR01Test.php`.
- **Batería de ataques:** `tests/ataques/` (ATQ-1 a ATQ-5). Importe `database/dia6.sql` y procéselos en P5 con la fuente `DEMO-F-ATQ`.
- **Seguridad:** [`docs/seguridad.md`](docs/seguridad.md). **Gobernanza:** [`docs/gobernanza.md`](docs/gobernanza.md). **Despliegue:** [`docs/despliegue.md`](docs/despliegue.md), con el usuario `preverix_app` (`database/usuario-app.sql`), no root.
- **Acta de aceptación:** [`docs/acta-aceptacion.md`](docs/acta-aceptacion.md). **Bitácora:** [`docs/bitacora-dia6.md`](docs/bitacora-dia6.md).
