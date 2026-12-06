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

**Stack:** PHP y MySQL sobre XAMPP (HTML, CSS y JavaScript sin frameworks) · API de Gemini con salida JSON estructurada · servidor MCP en Python de solo lectura · n8n para la orquestación · GitHub y diagramas Mermaid.
