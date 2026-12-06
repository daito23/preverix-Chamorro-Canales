---
inclusion: always
---
# Estructura y convenciones

## Carpetas del proyecto

```
preverix-Chamorro-Canales/
├─ .kiro/            steering y especificación
├─ docs/             D0, validación y ADR
├─ app/              páginas PHP de las pantallas
├─ app/assets/       CSS y JavaScript sin frameworks
├─ api/              endpoints PHP (ficha, evidencias, extractor, auditor, estratega, exportación)
├─ lib/              conexión PDO, validadores y servicios PHP
├─ db/               schema.sql, triggers.sql y seed_demo.sql
├─ mcp_server/       servidor MCP en Python (solo lectura)
├─ n8n/              flujos exportados en JSON
└─ .env.example      variables sin valores reales
```

## Convenciones de nombres
- Archivos PHP y JS: kebab-case (`extractor-claims.php`, `directorio.js`).
- Tablas MySQL: snake_case en singular (`organizacion`, `cargo`, `persona`, `vinculo`, `fuente`,
  `claim`, `expediente`, `celda_matriz`, `accion`, `validacion_usuario`).
- Campos: snake_case; clave primaria `id`; claves foráneas `id_<tabla>` (por ejemplo `id_fuente`).
- Fechas: `fecha_consulta`, `fecha_dato`, `creado_en`.
- Estados y vigencias: ENUM con los valores exactos de reglas-preverix.md.
- Identificadores: requisitos R-01…; invariantes INV-1…INV-8; celdas críticas C1, C2, C3; claims CL-0001…
- Personas simuladas: código `DEMO-001`, `DEMO-002`… con nombre evidentemente ficticio.
