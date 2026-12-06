# ADR-002 — El agente estratega lee los datos solo a través de un servidor MCP de solo lectura

- **Estado:** Aceptada
- **Fecha:** 2026-12-05
- **Autora:** Chamorro Canales Dafne
- **Invariantes relacionados:** INV-1, INV-5, INV-7
- **Requisitos relacionados:** R-02, R-15, R-18

## Contexto

El agente estratega usa IA para proponer el plan R01 (cargo, canal y siguiente paso). Recibe datos que vienen de fuentes externas, y esas fuentes pueden traer instrucciones incrustadas (INV-7). Si el agente tuviera acceso de escritura, una instrucción maliciosa en una fuente podría llevarlo a:

- cambiar el estado de evidencia de un claim,
- crear cargos o canales sin fuente (rompe INV-1),
- borrar versiones históricas (rompe INV-6).

Además, el plan solo puede apoyarse en claims vigentes registrados (R-15.1, R-18.4), y `tech.md` fija un servidor MCP en Python y un usuario MySQL de solo lectura.

## Decisión

1. **El agente no tiene conexión propia a MySQL.** Toda lectura del expediente y del directorio pasa por herramientas del servidor MCP en `mcp_server/server.py`.
2. **El servidor MCP solo ejecuta `SELECT`** y se conecta con un usuario MySQL que tiene únicamente el privilegio `SELECT` sobre la base de PREVERIX. El bloqueo de escritura lo aplica MySQL, no el código del agente.
3. **La salida del agente es un JSON de propuesta**, no una escritura. Cada paso lleva `id_claim_respaldo`; sin claims vigentes el paso va a `pasos_pendientes`.
4. **El plan tiene como máximo 5 pasos** (`max_pasos = 5` en la entrada del agente), y n8n controla el presupuesto de llamadas.

```mermaid
flowchart LR
    U[Ejecutivo comercial] --> W[App PHP - plan-r01.php]
    W --> N[n8n - flujo-estratega]
    N --> A[Agente estratega - Gemini]
    A -- "herramientas MCP (solo SELECT)" --> M[Servidor MCP Python]
    M -- "usuario MySQL con solo SELECT" --> D[(MySQL)]
    A -- "JSON del plan R01 (propuesta)" --> W
    W -- "escritura con PDO tras acción del usuario" --> D
```

## Alternativas consideradas

| Alternativa | Por qué se descartó |
|---|---|
| El agente consulta MySQL con el mismo usuario de la app PHP | Ese usuario tiene permisos de escritura; una instrucción incrustada podría modificar la evidencia. |
| Pasar al agente todo el contenido de la base en el prompt | Gasta llamadas y tokens, y el agente vería datos que no necesita (personas, historial). |
| Filtrar las consultas de escritura solo en el código Python | Depende de que el código no tenga errores; el permiso de MySQL es una barrera que no se puede saltar desde el agente. |

## Consecuencias

**Positivas**
- Aunque el agente obedeciera una instrucción incrustada, no puede modificar la base de evidencias.
- Cada recomendación es trazable a un `id_claim` concreto.
- Se puede verificar con un smoke test: un `INSERT`, `UPDATE` o `DELETE` desde el usuario del MCP debe fallar (escenario V-11 en [validacion.md](../validacion.md)).

**Negativas y riesgos**
- Hay que mantener dos usuarios MySQL y un proceso Python adicional en XAMPP.
- El solo-lectura protege los datos, pero no garantiza que el **plan** ignore instrucciones incrustadas: falta una propiedad de corrección para el agente (hallazgo H-08 en [validacion.md](../validacion.md)).
