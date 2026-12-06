# ADR-001 — Modelo de evidencias: claim con fuente obligatoria y versionado sin sobrescritura

- **Estado:** Aceptada
- **Fecha:** 2026-12-05
- **Autora:** Chamorro Canales Dafne
- **Invariantes relacionados:** INV-1, INV-2, INV-3, INV-4, INV-5, INV-6, INV-8
- **Requisitos relacionados:** R-01, R-04, R-06, R-10, R-11, R-16

## Contexto

PREVERIX solo es útil si cada cargo o canal que muestra se puede rastrear hasta una fuente oficial con fecha. El problema del usuario es justamente lo contrario: «nombres sueltos, sin fuente ni fecha». Además:

- Una corrección no puede borrar lo que se sabía antes (INV-6).
- El cargo existe aunque no se conozca quién lo ocupa, y una persona puede no tener cargo (INV-3).
- Los datos personales reales están prohibidos salvo que la organización los publique (INV-8).
- El stack obliga a usar MySQL con InnoDB, claves foráneas, NOT NULL y CHECK (`tech.md`).

Había que decidir dónde vive la evidencia y cómo se impide que se guarde un dato sin respaldo.

## Decisión

1. **La unidad de evidencia es el `claim`** (afirmación), no el cargo ni la persona. Cargo, persona y vínculo guardan solo identidad y estructura; todo lo que se afirma sobre ellos es un claim.
2. **`claim.id_fuente` es NOT NULL y clave foránea InnoDB.** La regla se aplica en dos capas: la base de datos rechaza la fila y PHP valida antes del `INSERT` y registra el rechazo en `rechazo_claim`.
3. **`fuente` guarda dos fechas:** `fecha_consulta` (DATE NOT NULL) y `fecha_dato` (opcional, nunca posterior a `fecha_consulta`).
4. **Cargo, persona y vínculo son tablas separadas.** El titular de un cargo solo existe como fila en `vinculo`.
5. **Versionado por fila nueva:** una corrección inserta un claim con `numero_version + 1` y marca el anterior con `es_historico = true`, en una sola transacción PDO con rollback.
6. **El estado de evidencia vive en el claim; la validación del usuario vive aparte**, en `validacion_usuario`, para no mezclar el testimonio con la evidencia pública.

```mermaid
erDiagram
    fuente ||--o{ claim : "respalda (NOT NULL)"
    cargo |o--o{ claim : "referido en"
    persona |o--o{ claim : "referida en"
    cargo ||--o{ vinculo : "ocupa"
    persona ||--o{ vinculo : "tiene"
    claim ||--o{ validacion_usuario : "recibe (registro paralelo)"
```

## Alternativas consideradas

| Alternativa | Por qué se descartó |
|---|---|
| Guardar fuente y fecha como columnas del cargo | Un cargo puede tener varias afirmaciones con fuentes y fechas distintas; se perdería cuál fuente respalda qué dato. |
| Validar la fuente solo en PHP | Un error de código o una inserción manual podría guardar un claim sin fuente. La restricción en MySQL lo impide siempre. |
| `UPDATE` en el mismo registro con una tabla de auditoría aparte | Dos lugares para la misma verdad; la reversión desde la interfaz está fuera de alcance y una fila nueva por versión es más simple de consultar. |
| Titular como columna de `cargo` | Rompe INV-3: no permite un cargo sin titular conocido ni una persona sin cargo. |

## Consecuencias

**Positivas**
- INV-1 se cumple aunque falle la validación de la aplicación.
- El historial completo queda en la tabla `claim` y se consulta con un `ORDER BY numero_version DESC`.
- El directorio puede calcular la insignia de cada cargo a partir de sus claims.

**Negativas y riesgos**
- Las consultas del directorio necesitan unir `cargo`, `claim` y `fuente`, y filtrar `es_historico = false`.
- La tabla `claim` crece con cada corrección; es aceptable para un único expediente.
- Quedan pendientes de esta decisión los hallazgos H-06 (campos de autor y dominio en `fuente`), H-11 (qué se guarda en `rechazo_claim`) y H-12 (si `estado_vigencia` se almacena o se calcula), registrados en [validacion.md](../validacion.md).
