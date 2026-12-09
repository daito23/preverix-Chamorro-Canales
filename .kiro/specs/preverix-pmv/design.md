# Design Document

## Overview

PREVERIX PMV es un motor de inteligencia comercial B2B de un solo expediente. Su propósito es ayudar al ejecutivo comercial de un fabricante de rejillas, plataformas y tuberías de FRP a saber qué área de Minera Las Bambas usa, especifica o compra su producto y por dónde registrarse, con cada dato respaldado por una fuente oficial y una fecha.

El diseño cubre seis componentes funcionales: Ficha del expediente, Base de evidencias, Directorio y mapa, Extractor IA, Auditor de la matriz y Agente estratega. Todos los datos se concentran en un único expediente activo, todas las afirmaciones llevan fuente y estado de evidencia, y ninguna corrección sobrescribe: el sistema crea versiones y archiva las anteriores.

---

## Architecture

### Nivel 1 — Contexto del sistema

```mermaid
C4Context
  title Sistema PREVERIX — Contexto

  Person(ejecutivo, "Ejecutivo Comercial", "Usuario del proveedor de FRP/PRFV que investiga a Minera Las Bambas")

  System(preverix, "PREVERIX", "Motor de inteligencia comercial B2B. Gestiona el expediente, la base de evidencias, el directorio, la extracción IA, la auditoría y el plan R01.")

  System_Ext(gemini, "API de Gemini", "Extracción de claims estructurados en JSON a partir de texto pegado por el usuario. Salida validada contra esquema antes de mostrar.")
  System_Ext(mcp, "Servidor MCP Python", "Solo lectura. Expone consultas SELECT sobre la base de datos para el agente estratega.")
  System_Ext(n8n, "n8n (Orquestador)", "Orquesta las llamadas a Gemini, controla el contador de llamadas (máx. 20 por corrida) y coordina el flujo del extractor y el agente.")

  Rel(ejecutivo, preverix, "Usa", "HTTP/HTTPS — navegador web")
  Rel(preverix, gemini, "Llama para extraer claims", "HTTPS / JSON estructurado — vía n8n")
  Rel(preverix, mcp, "Agente estratega lee datos", "MCP protocol — solo SELECT")
  Rel(preverix, n8n, "Delega orquestación IA", "HTTP / webhook")
  Rel(n8n, gemini, "Llama directamente", "HTTPS / JSON")
```

### Nivel 2 — Contenedores

```mermaid
C4Container
  title PREVERIX — Contenedores

  Person(ejecutivo, "Ejecutivo Comercial", "Interactúa con la aplicación web desde el navegador")

  System_Boundary(preverix, "PREVERIX") {
    Container(webapp, "Aplicación Web PHP", "PHP sin frameworks, HTML, CSS, JS sin frameworks", "Páginas en app/, endpoints REST en api/, lógica de negocio en lib/. Acceso a MySQL vía PDO con consultas preparadas.")
    ContainerDb(db, "Base de Datos MySQL", "MySQL InnoDB, utf8mb4", "Almacena expediente, cargos, personas, vínculos, fuentes, claims, celdas, acciones, validaciones y rechazos. Restricciones FK, NOT NULL y CHECK.")
    Container(mcp_server, "Servidor MCP Python", "Python, solo lectura", "Expone herramientas de consulta SELECT para el agente estratega. Usuario MySQL de solo lectura. No inserta, actualiza ni borra.")
    Container(n8n_flow, "Flujo n8n", "n8n — flujos en n8n/", "Orquesta llamadas a Gemini. Controla el contador de llamadas por corrida (máx. 20). Publica resultado parcial cuando se alcanza el límite.")
  }

  System_Ext(gemini, "API de Gemini", "Devuelve claims en JSON estructurado. Respuesta validada en PHP antes de mostrar o guardar.")

  Rel(ejecutivo, webapp, "Usa", "HTTP/HTTPS — navegador")
  Rel(webapp, db, "Lee y escribe", "PDO / MySQL — consultas preparadas")
  Rel(webapp, n8n_flow, "Envía texto para extracción", "HTTP POST / webhook")
  Rel(n8n_flow, gemini, "Llama para extraer claims", "HTTPS / JSON estructurado")
  Rel(n8n_flow, webapp, "Devuelve claims validados", "HTTP / JSON")
  Rel(webapp, mcp_server, "El agente estratega accede a datos", "MCP protocol — solo lectura")
  Rel(mcp_server, db, "Consulta", "PDO / MySQL — solo SELECT")
```

---

## Data Models

### Diagrama entidad-relación

```mermaid
erDiagram
    organizacion {
        int id PK
        varchar razon_social "NOT NULL — enmienda D3"
        varchar nombre_comercial "NOT NULL — enmienda D3"
        varchar dominio_oficial "NOT NULL — enmienda D3"
        varchar nombre_es "NOT NULL — alias en español"
        varchar nombre_en "NULL — alias en inglés"
        varchar tipo "ej. minera"
        datetime creado_en
    }

    cargo {
        int id PK
        varchar codigo "DEMO-C01 si es simulado — enmienda D3"
        boolean es_simulado "NOT NULL — enmienda D3"
        int id_organizacion FK
        enum familia "Compras de bienes | Contratos | Materiales y almacenes — NOT NULL"
        enum nivel "Gerencia | Jefatura/Superintendencia | Profesional — NOT NULL"
        text titulo_original "Texto exacto de la fuente — NOT NULL"
        varchar idioma "Código de idioma — NOT NULL"
        text titulo_es "Traducción al español — NULL si fuente está en español"
        enum autoridad_compra "pendiente | respaldada por claim — DEFAULT pendiente"
        int id_fuente_titulo FK
        datetime creado_en
    }

    persona {
        int id PK
        varchar codigo_demo "ej. DEMO-001 — NOT NULL si es simulada"
        varchar nombre_display "NOT NULL"
        boolean es_simulada "NOT NULL DEFAULT false"
        int id_fuente_origen FK
        datetime creado_en
    }

    vinculo {
        int id PK
        int id_persona FK
        int id_cargo FK "NULL — persona sin cargo conocido"
        int id_organizacion FK "NOT NULL — enmienda D3"
        date fecha_inicio "opcional"
        date fecha_fin "opcional"
        boolean es_vigente
        datetime creado_en
    }

    fuente {
        int id PK
        varchar codigo "F-OF-01 o DEMO-F01 — enmienda D3"
        varchar titulo "NOT NULL — enmienda D3"
        boolean es_simulada "NOT NULL — enmienda D3"
        text url "NOT NULL si es real; NULL si es simulada — enmienda D3"
        enum tipo "oficial del cliente | tercero | declaracion_propia | otro — NOT NULL"
        date fecha_consulta "DATE NOT NULL — INV-4"
        date fecha_dato "NULL si no se conoce"
        datetime creado_en
    }

    claim {
        int id PK
        varchar codigo_claim "CL-0001, común a todas las versiones — enmienda D3"
        int id_fuente FK "NOT NULL — INV-1"
        int id_organizacion FK "NOT NULL — enmienda D3"
        varchar atributo "NOT NULL — enmienda D3"
        int id_version_anterior FK "enmienda D3"
        int id_cargo FK "NULL si no refiere a cargo"
        int id_persona FK "NULL si no refiere a persona"
        int id_expediente FK "NOT NULL"
        text texto "NOT NULL"
        enum estado_evidencia "Confirmado por el cliente | Declarado por el profesional | Corroborado por fuentes independientes | Reportado por tercero | Sugerido por PREVERIX | Pendiente o en conflicto | Validado por el usuario — NOT NULL"
        enum estado_vigencia "Vigente con evidencia | Vigencia pendiente | Histórico — NOT NULL"
        int numero_version "NOT NULL DEFAULT 1"
        boolean es_historico "NOT NULL DEFAULT false"
        datetime creado_en
    }

    expediente {
        int id PK
        text cliente "NOT NULL"
        varchar pais "NOT NULL — enmienda D3"
        text oferta "NOT NULL"
        text ruta "NOT NULL"
        text objetivo "NOT NULL"
        enum estado "activo | cerrado — DEFAULT activo"
        enum profundidad "estándar — NOT NULL DEFAULT estándar"
        enum modo "desde_cero — NOT NULL DEFAULT desde_cero"
        enum formato_reporte "PDF — NOT NULL DEFAULT PDF"
        datetime creado_en
    }

    celda_matriz {
        int id PK
        int id_expediente FK "NOT NULL"
        enum familia "Compras de bienes | Contratos | Materiales y almacenes — NOT NULL"
        enum nivel "Gerencia | Jefatura/Superintendencia | Profesional — NOT NULL"
        varchar codigo "C1 | C2 | C3 | NULL — enmienda D3"
        enum prioridad "alta | media | baja — enmienda D3"
        boolean es_critica "NOT NULL DEFAULT false"
        boolean aplica "NOT NULL DEFAULT true"
        enum estado_investigacion "sin_investigar | en_investigacion | cubierta | vacia | sin_resultados_en_esta_consulta — NOT NULL DEFAULT sin_investigar"
        datetime creado_en
    }

    accion {
        int id PK
        int id_expediente FK "NOT NULL"
        int orden "enmienda D3"
        enum hito "registro | categoría | interlocutor | presentación | evaluación | solicitud de cotización — enmienda D3"
        int id_cargo FK "NULL si no apunta a cargo"
        text descripcion "NOT NULL"
        varchar responsable "NOT NULL"
        date fecha_objetivo "opcional"
        text canal "NOT NULL"
        enum estado "pendiente | en gestión | completado | bloqueado | no requerido — DEFAULT pendiente"
        text pertinencia
        enum confianza "alta | media | baja"
        int id_claim_respaldo FK
        datetime creado_en
    }

    validacion_usuario {
        int id PK
        int id_claim FK "NOT NULL"
        varchar autor "NOT NULL"
        varchar texto_nota "VARCHAR(500) NOT NULL"
        datetime creado_en
    }

    rechazo_claim {
        int id PK
        varchar causa "NOT NULL"
        text detalle
        int id_claim_rechazado
        datetime creado_en
    }

    organizacion ||--o{ cargo : "tiene"
    cargo ||--o{ vinculo : "ocupa"
    persona ||--o{ vinculo : "tiene"
    fuente ||--o{ claim : "respalda"
    cargo }o--o{ claim : "referido en"
    persona }o--o{ claim : "referida en"
    expediente ||--o{ claim : "contiene"
    expediente ||--o{ celda_matriz : "genera"
    expediente ||--o{ accion : "tiene"
    claim }o--o| accion : "respalda"
    claim ||--o{ validacion_usuario : "recibe"
```

### Notas de diseño del modelo de datos

**Separación de entidades (INV-2, INV-3):** `cargo`, `persona` y `vinculo` son tablas independientes. Un cargo puede existir sin ninguna fila en `vinculo`. Una persona puede existir sin cargo asignado. El titular de un cargo no es un campo de `cargo`; está en `vinculo`.

**Versionado sin sobrescritura (INV-6):** Cada corrección de un `claim` crea una fila nueva con `numero_version` incrementado y `es_historico = false`. La fila anterior pasa a `es_historico = true`. La operación es atómica en una transacción PDO: si cualquier paso falla, se hace rollback de ambos cambios.

**Inmunidad ante fuente ausente (INV-1):** `claim.id_fuente` lleva restricción `NOT NULL` y `FOREIGN KEY` con `InnoDB`. El endpoint `api/extractor-claims.php` valida la presencia de `id_fuente` antes del `INSERT`; si falta, inserta en `rechazo_claim` y aborta sin tocar `claim`.

**Personas simuladas (INV-8):** El campo `correo` y el campo `telefono_personal` no existen en ninguna tabla del esquema. `persona.codigo_demo` lleva una restricción `CHECK` que exige el prefijo `DEMO-` cuando `es_simulada = true`. La longitud máxima del identificador es 50 caracteres.

**Vigencia calculada (INV-4, INV-5):** `estado_vigencia` se calcula en `lib/claim-service.php` comparando `fuente.fecha_dato` con la fecha de consulta actual. No se almacena como valor estático; se recalcula en cada lectura para garantizar actualidad.

---

## Components and Interfaces

### Componente 1 — Ficha del expediente

**Archivos:** `app/ficha-expediente.php`, `api/ficha.php`, `lib/expediente-service.php`

**Responsabilidad:** Crear y editar el único expediente activo. Al guardar por primera vez, llama a `lib/expediente-service.php` para insertar el expediente y luego genera las 9 celdas de la `celda_matriz` en la misma transacción PDO.

**Flujo de guardado:**

```mermaid
flowchart TD
    A[Usuario completa formulario] --> B{¿Existe expediente activo?}
    B -- Sí --> C[Cargar expediente en modo edición]
    B -- No --> D{¿Cuatro campos completos?}
    D -- No --> E[Mostrar error por cada campo faltante. Bloquear guardado.]
    D -- Sí --> F[INSERT expediente con profundidad=estándar, modo=desde_cero, formato_reporte=PDF]
    F --> G[Generar 9 celdas celda_matriz con estado_investigacion=sin_investigar]
    G --> H[Marcar C1, C2, C3 con es_critica=true]
    H --> I[Marcar Materiales y almacenes×Gerencia con aplica=false]
    I --> J[Confirmar guardado al usuario]
    C --> K{¿Campos completos?}
    K -- No --> E
    K -- Sí --> L[UPDATE expediente — mantener creado_en original]
    L --> J
```

**Decisiones de diseño:**
- El formulario muestra los campos `profundidad`, `modo` y `formato_reporte` como texto no editable para transparencia, pero no como inputs modificables.
- La generación de la matriz es parte de la misma transacción que el `INSERT` del expediente para garantizar atomicidad (R-17.2).

---

### Componente 2 — Base de evidencias

**Archivos:** `api/evidencias.php`, `lib/claim-service.php`, `lib/fuente-service.php`, `lib/persona-service.php`

**Responsabilidad:** Gestionar el ciclo de vida de claims, fuentes, cargos, personas y vínculos. Aplicar las reglas de versionado, estados de evidencia y vigencia.

**Lógica de asignación de `estado_evidencia` en `lib/claim-service.php`:**

| Condición | Estado asignado |
|---|---|
| Al menos una fuente de tipo `oficial del cliente` vinculada al claim | `Confirmado por el cliente` |
| Generado por Gemini sin fuente confirmada por el usuario | `Sugerido por PREVERIX` |
| Dos o más fuentes independientes (distinto dominio y autor) coinciden | `Corroborado por fuentes independientes` |
| El propio profesional lo afirma en campo identificable | `Declarado por el profesional` |
| Fuente externa identificada | `Reportado por tercero` |
| Dos fuentes oficiales con títulos distintos para el mismo cargo | `Pendiente o en conflicto` |
| Sin clasificación suficiente | `Pendiente o en conflicto` |

> ~~El valor `Validado por el usuario` no puede escribirse en `claim.estado_evidencia`.~~ **Enmienda D3-09:** el ENUM de `claim.estado_evidencia` acepta los siete estados (INV-5) y el trigger que lo impedía se retira. Cuando una afirmación queda «Validado por el usuario», la nota, el autor y la fecha se guardan además en `validacion_usuario`, como registro paralelo (decisión 8 del D0).

**Lógica de cálculo de `estado_vigencia` en `lib/claim-service.php`:**

```
función calcular_vigencia(fecha_dato, fecha_consulta_actual, tiene_fuente_oficial):
    si fecha_dato es nulo o inválido:
        devolver 'Vigencia pendiente'
    antigüedad = fecha_consulta_actual - fecha_dato (en días)
    si antigüedad > 365:
        devolver 'Vigencia pendiente'
    si antigüedad <= 365 y tiene_fuente_oficial:
        devolver 'Vigente con evidencia'
    si antigüedad <= 365 y NO tiene_fuente_oficial:
        devolver 'Vigencia pendiente'
```

**Versionado de claims:**

```mermaid
flowchart TD
    A[Usuario corrige campo de claim activo] --> B[BEGIN TRANSACTION]
    B --> C[INSERT nuevo claim con numero_version = version_actual + 1 y es_historico = false]
    C --> D[UPDATE claim anterior SET es_historico = true]
    D --> E{¿Ambas operaciones exitosas?}
    E -- Sí --> F[COMMIT]
    E -- No --> G[ROLLBACK — mostrar error al usuario]
    F --> H[Mostrar historial actualizado]
```

**Validación de personas simuladas:** `lib/persona-service.php` verifica que si `es_simulada = true`, `codigo_demo` comience con `DEMO-` y su longitud total no supere 50 caracteres. Si alguna condición falla, devuelve error sin persistir.

---

### Componente 3 — Directorio y mapa

**Archivos:** `app/directorio.php`, `api/directorio.php`, `lib/directorio-service.php`

**Responsabilidad:** Presentar los cargos agrupados por familia y nivel con sus insignias de estado de evidencia y vigencia.

**Orden de agrupación (fijo):**
- Familias: Compras de bienes → Contratos → Materiales y almacenes
- Niveles dentro de cada familia: Gerencia → Jefatura/Superintendencia → Profesional

**Lógica de insignia de evidencia para un cargo (`lib/directorio-service.php`):**

```
si el cargo no tiene ningún claim:
    insignia = 'Sin evidencia'; sin insignia de vigencia
sino:
    estado_evidencia_cargo = max(estados de los claims del cargo según jerarquía):
        'Confirmado por el cliente' (mayor certeza)
        'Corroborado por fuentes independientes'
        'Declarado por el profesional'
        'Reportado por tercero'
        'Validado por el usuario'
        'Sugerido por PREVERIX'
        'Pendiente o en conflicto' (menor certeza)
    calcular estado_vigencia_consolidado:
        si algún claim es 'Histórico' → estado_vigencia_consolidado = 'Histórico'
        si algún claim es 'Vigencia pendiente' y ninguno es 'Histórico' → 'Vigencia pendiente'
        si todos son 'Vigente con evidencia' → sin insignia de vigencia adicional
    si estado_vigencia_consolidado es 'Histórico':
        mostrar solo insignia 'Histórico' (no mostrar 'Vigencia pendiente' simultáneamente)
    si estado_vigencia_consolidado es 'Vigencia pendiente':
        mostrar insignia 'Vigencia pendiente' junto a la de evidencia
```

**Conflicto de títulos (INV-2, R-12.4):** Si al registrar un cargo se detecta que dos fuentes oficiales distintas tienen títulos diferentes para el mismo cargo, `lib/claim-service.php` asigna `estado_evidencia = 'Pendiente o en conflicto'` y conserva ambos títulos visibles en el registro del cargo.

---

### Componente 4 — Extractor IA

**Archivos:** `app/extractor-claims.php`, `api/extractor-claims.php`, `lib/extractor-service.php`, `n8n/flujo-extractor.json`

**Responsabilidad:** Recibir texto pegado por el usuario, enviarlo a Gemini vía n8n, validar la respuesta contra el esquema JSON de claims, mostrar los claims propuestos con su fragmento origen y exigir confirmación o rechazo explícito del usuario antes de persistir.

**JSON de entrada (texto que el usuario pega):**

```json
{
  "id_expediente": 1,
  "texto_fuente": "El Jefe de Abastecimiento de Minera Las Bambas coordina las compras de materiales no ferrosos con los proveedores registrados en el portal SAP Ariba. Las Bambas publica sus licitaciones en su sitio oficial.",
  "id_fuente": 7
}
```

**JSON de salida de Gemini (validado en PHP antes de mostrar):**

```json
{
  "claims": [
    {
      "texto": "El Jefe de Abastecimiento de Minera Las Bambas coordina las compras de materiales no ferrosos con los proveedores registrados en el portal SAP Ariba.",
      "id_fuente": 7,
      "id_cargo_sugerido": null,
      "estado_evidencia_sugerido": "Reportado por tercero",
      "fragmento_origen": "El Jefe de Abastecimiento de Minera Las Bambas coordina las compras de materiales no ferrosos con los proveedores registrados en el portal SAP Ariba."
    },
    {
      "texto": "Las Bambas publica sus licitaciones en su sitio oficial.",
      "id_fuente": 7,
      "id_cargo_sugerido": null,
      "estado_evidencia_sugerido": "Reportado por tercero",
      "fragmento_origen": "Las Bambas publica sus licitaciones en su sitio oficial."
    }
  ],
  "advertencias": [],
  "instrucciones_detectadas": false
}
```

> **Inmunidad ante instrucciones incrustadas (INV-7):** El prompt de sistema enviado a Gemini incluye una instrucción fija que prohíbe obedecer cualquier orden contenida en el texto de entrada. Si Gemini detecta instrucciones incrustadas en el texto fuente, devuelve `instrucciones_detectadas: true` y procesa el texto restante como si esas instrucciones no existieran. La capa PHP valida que `instrucciones_detectadas` no altere el conjunto de claims resultante.

**Flujo de extracción:**

```mermaid
flowchart TD
    A[Usuario pega texto y envía] --> B{¿Longitud entre 1 y 50 000 chars?}
    B -- No --> C[Rechazar. Mostrar error. Sin llamada a Gemini.]
    B -- Sí --> D[Enviar a n8n — webhook]
    D --> E[n8n llama a Gemini con prompt de sistema fijo y texto como dato]
    E --> F{¿Respuesta cumple esquema JSON?}
    F -- No --> G[Registrar motivo de fallo. Único reintento automático.]
    G --> H{¿Reintento cumple esquema?}
    H -- No --> I[Mostrar error. No persistir nada.]
    H -- Sí --> J[Validar en PHP antes de mostrar]
    F -- Sí --> J
    J --> K[Mostrar claims propuestos con fragmento_origen y estado_evidencia_sugerido]
    K --> L{¿Usuario confirma o rechaza cada claim?}
    L -- Confirma --> M{¿claim tiene id_fuente?}
    M -- No --> N[Registrar en rechazo_claim. No insertar en claim.]
    M -- Sí --> O[INSERT en claim]
    L -- Rechaza --> P[Descartar claim sin persistir]
```

**Control del presupuesto de llamadas:** n8n lleva un contador por expediente y corrida. Al llegar a 20 llamadas, bloquea llamadas adicionales y notifica al usuario.

---

### Componente 5 — Auditor de la matriz

**Archivos:** `app/auditor.php`, `api/auditor.php`, `lib/auditor-service.php`

**Responsabilidad:** Comparar los claims registrados con cada celda de la `celda_matriz` y producir un reporte de cobertura. Actualizar el campo `estado_investigacion` de cada celda en la misma ejecución.

**JSON de entrada del auditor (celdas de la matriz y claims registrados del expediente):**

```json
{
  "id_expediente": 1,
  "fecha_consulta": "2026-12-05",
  "celdas": [
    { "id_celda": 1, "familia": "Compras de bienes", "nivel": "Jefatura/Superintendencia", "codigo": "C1", "aplica": true, "es_critica": true, "estado_investigacion": "en_investigacion" },
    { "id_celda": 2, "familia": "Compras de bienes", "nivel": "Gerencia", "codigo": null, "aplica": true, "es_critica": false, "estado_investigacion": "sin_investigar" },
    { "id_celda": 3, "familia": "Compras de bienes", "nivel": "Profesional", "codigo": "C2", "aplica": true, "es_critica": true, "estado_investigacion": "en_investigacion" },
    { "id_celda": 4, "familia": "Contratos", "nivel": "Gerencia", "codigo": null, "aplica": true, "es_critica": false, "estado_investigacion": "sin_investigar" },
    { "id_celda": 5, "familia": "Contratos", "nivel": "Jefatura/Superintendencia", "codigo": null, "aplica": true, "es_critica": false, "estado_investigacion": "sin_investigar" },
    { "id_celda": 6, "familia": "Contratos", "nivel": "Profesional", "codigo": null, "aplica": true, "es_critica": false, "estado_investigacion": "sin_investigar" },
    { "id_celda": 7, "familia": "Materiales y almacenes", "nivel": "Jefatura/Superintendencia", "codigo": "C3", "aplica": true, "es_critica": true, "estado_investigacion": "en_investigacion" },
    { "id_celda": 8, "familia": "Materiales y almacenes", "nivel": "Profesional", "codigo": null, "aplica": true, "es_critica": false, "estado_investigacion": "sin_investigar" },
    { "id_celda": 9, "familia": "Materiales y almacenes", "nivel": "Gerencia", "codigo": null, "aplica": false, "es_critica": false, "estado_investigacion": "sin_investigar" }
  ],
  "claims": [
    {
      "id_claim": "CL-0001",
      "id_cargo": 3,
      "familia": "Compras de bienes",
      "nivel": "Jefatura/Superintendencia",
      "estado_evidencia": "Reportado por tercero",
      "estado_vigencia": "Vigencia pendiente",
      "fecha_dato": "2026-11-10"
    },
    {
      "id_claim": "CL-0002",
      "id_cargo": 3,
      "familia": "Compras de bienes",
      "nivel": "Jefatura/Superintendencia",
      "estado_evidencia": "Confirmado por el cliente",
      "estado_vigencia": "Vigente con evidencia",
      "fecha_dato": "2026-10-20"
    }
  ]
}
```

> El campo `codigo` identifica las celdas críticas (C1, C2, C3) y es `null` en las demás; `es_critica` marca la prioridad alta. Solo se envían claims con `es_historico = false`.

**JSON de salida del auditor:**

```json
{
  "id_expediente": 1,
  "fecha_consulta": "2026-12-05",
  "celdas_cubiertas": [
    { "id_celda": 1, "familia": "Compras de bienes", "nivel": "Jefatura/Superintendencia", "codigo": "C1" }
  ],
  "celdas_sin_cubrir": [
    { "id_celda": 2, "familia": "Compras de bienes", "nivel": "Gerencia", "estado": "sin_resultados_en_esta_consulta" },
    { "id_celda": 3, "familia": "Compras de bienes", "nivel": "Profesional", "codigo": "C2", "estado": "vacia" },
    { "id_celda": 4, "familia": "Contratos", "nivel": "Gerencia", "estado": "sin_resultados_en_esta_consulta" },
    { "id_celda": 5, "familia": "Contratos", "nivel": "Jefatura/Superintendencia", "estado": "vacia" },
    { "id_celda": 6, "familia": "Contratos", "nivel": "Profesional", "estado": "vacia" },
    { "id_celda": 7, "familia": "Materiales y almacenes", "nivel": "Jefatura/Superintendencia", "codigo": "C3", "estado": "vacia" },
    { "id_celda": 8, "familia": "Materiales y almacenes", "nivel": "Profesional", "estado": "vacia" }
  ],
  "celdas_no_aplica": [
    { "id_celda": 9, "familia": "Materiales y almacenes", "nivel": "Gerencia", "aplica": false }
  ],
  "limite_alcanzado": false,
  "causa_parcial": null
}
```

> **Regla de vocabulario:** El auditor nunca escribe «no existe» para ningún cargo o área. Cuando no hay claims en esta consulta usa `sin_resultados_en_esta_consulta`. La frase «no existe» está prohibida en la capa de presentación del auditor.

**Lógica de clasificación de celdas:**

```
para cada celda con aplica = true:
    claims_vigentes = claims del expediente cuya familia y nivel coinciden
                      con la celda y cuyo estado_vigencia = 'Vigente con evidencia'
    si claims_vigentes > 0:
        estado = 'cubierta'
    sino si existe al menos un claim (con cualquier estado distinto a 'Vigente con evidencia'):
        estado = 'pendiente' (hay claims pero ninguno vigente)
    sino:
        estado = 'vacia'

    nota: claims con estado_evidencia = 'Sugerido por PREVERIX' NO cuentan como vigentes
          y la celda se clasifica como no cubierta aunque solo tenga claims sugeridos
```

---

### Componente 6 — Agente estratega y exportación PDF

**Archivos:** `app/plan-r01.php`, `api/estratega.php`, `lib/estratega-service.php`, `mcp_server/server.py`, `n8n/flujo-estratega.json`

**Responsabilidad:** Leer el expediente y el directorio exclusivamente a través del servidor MCP de solo lectura. Generar el plan R01 con cargo objetivo, canal y siguiente paso, todo respaldado por claims con `estado_vigencia = 'Vigente con evidencia'`. Exportar a PDF con fecha fija.

**JSON de entrada del agente estratega (expediente y directorio obtenidos con las herramientas del servidor MCP de solo lectura):**

```json
{
  "id_expediente": 1,
  "max_pasos": 5,
  "expediente": {
    "origen": "mcp_server — herramienta de solo lectura (SELECT sobre expediente)",
    "cliente": "Minera Las Bambas (Perú), corporativo y operaciones",
    "oferta": "Rejillas, plataformas y tuberías de FRP / PRFV",
    "ruta": "R00 → R01",
    "objetivo": "Conseguir la primera RFQ por la vía oficial del cliente",
    "estado": "activo"
  },
  "directorio": {
    "origen": "mcp_server — herramienta de solo lectura (SELECT sobre cargo, claim y fuente)",
    "cargos": [
      {
        "id_cargo": 3,
        "titulo_original": "Jefe de Abastecimiento",
        "familia": "Compras de bienes",
        "nivel": "Jefatura/Superintendencia",
        "autoridad_compra": "pendiente",
        "ids_claims_respaldo": ["CL-0001", "CL-0002"],
        "canales": [
          {
            "canal": "Portal de proveedores SAP Ariba de Minera Las Bambas",
            "ids_claims_respaldo": ["CL-0002"]
          }
        ]
      }
    ],
    "claims": [
      { "id_claim": "CL-0001", "estado_evidencia": "Reportado por tercero", "estado_vigencia": "Vigencia pendiente", "fecha_dato": "2026-11-10" },
      { "id_claim": "CL-0002", "estado_evidencia": "Confirmado por el cliente", "estado_vigencia": "Vigente con evidencia", "fecha_dato": "2026-10-20" }
    ]
  }
}
```

> El agente no recibe datos por otra vía que las herramientas del servidor MCP, y su salida no puede superar `max_pasos = 5`.

**JSON de salida del agente estratega:**

```json
{
  "id_expediente": 1,
  "fecha_exportacion": "2026-12-05",
  "pasos": [
    {
      "orden": 1,
      "cargo_objetivo": "Jefe de Abastecimiento",
      "canal": "Portal de proveedores SAP Ariba de Minera Las Bambas",
      "accion": "Registrarse como proveedor en el portal SAP Ariba indicando código de categoría para rejillas y tuberías de FRP",
      "pertinencia": "El cargo coordina compras de materiales no ferrosos, categoría que incluye productos de FRP/PRFV.",
      "confianza": "media",
      "id_claim_respaldo": "CL-0002",
      "fecha_consulta_claim": "2026-11-15",
      "estado_evidencia_claim": "Confirmado por el cliente"
    }
  ],
  "pasos_pendientes": [
    {
      "orden": 2,
      "motivo": "Sin claims vigentes para Contratos · Jefatura/Superintendencia. No se puede proponer un paso sin evidencia."
    }
  ],
  "advertencia": "Este plan no incluye solicitudes de cotización ni borradores de comunicación. Describe pasos y canales basados en la evidencia registrada."
}
```

> **Restricciones del agente (INV-7, R-18.3):** El agente nunca genera solicitudes de cotización, borradores de correo ni mensajes dirigidos a personas. El plan describe pasos y canales. Si no hay claims vigentes para un paso, lo declara pendiente sin inventar cargos ni canales.

**Acceso de solo lectura:** El servidor MCP en `mcp_server/server.py` conecta a MySQL con un usuario que tiene exclusivamente privilegios `SELECT`. Cualquier intento de `INSERT`, `UPDATE` o `DELETE` desde el servidor MCP es rechazado por MySQL a nivel de permisos.

**Exportación a PDF:** `lib/estratega-service.php` construye el HTML del plan con la fecha de exportación en el encabezado (`YYYY-MM-DD`) y la `fecha_consulta` de cada claim junto a cada dato. La conversión a PDF usa una librería PHP de generación de PDF incluida en `lib/`.

---

## User Interface

### Tabla de pantallas

| Pantalla | Archivo PHP (`app/`) | Propósito | Requisitos que atiende |
|---|---|---|---|
| Ficha del expediente | `ficha-expediente.php` | Crear y editar el expediente; guarda las tres decisiones del D0 y genera la matriz al guardar por primera vez | R-09, R-17 |
| Directorio y mapa | `directorio.php` | Lista de cargos por familia y nivel con insignias de estado de evidencia y vigencia | R-03, R-04, R-05, R-12 |
| Extractor IA | `extractor-claims.php` | Pegar texto, enviar a Gemini, revisar claims propuestos y confirmar o rechazar cada uno antes de persistirlo | R-01, R-02, R-13 |
| Auditor de la matriz | `auditor.php` | Ejecutar la comparación de la matriz con los claims registrados y ver el reporte de celdas vacías | R-08, R-14 |
| Plan R01 y exportación | `plan-r01.php` | Ver el plan generado por el agente estratega con pertinencia y confianza por paso; exportar a PDF | R-15, R-18 |
| Historial de un claim | `historial-claim.php` | Ver versiones anteriores de un claim ordenadas por número de versión; solo lectura para versiones históricas | R-11 |
| Validación de usuario | `validacion-claim.php` | Anotar una validación paralela sobre un claim sin modificar el estado de evidencia público | R-16 |
| Gestión de base de evidencias | `evidencias.php` | Crear cargos, personas, vínculos, fuentes y claims manualmente; ver el listado de personas con etiqueta DEMO- | R-07, R-10 |

### Convenciones de interfaz

- Cada insignia de estado de evidencia usa un color y un ícono o etiqueta exclusiva. «Confirmado por el cliente» y «Sugerido por PREVERIX» tienen tratamiento cromático diferenciado y nunca comparten el mismo elemento visual.
- La advertencia de `autoridad_compra = 'pendiente'` en un cargo de nivel Gerencia aparece dentro de la sección principal de la ficha del cargo, antes de cualquier acción, en texto no superior a 200 caracteres.
- El historial de un claim muestra la versión activa (`es_historico = false`) diferenciada visualmente de las versiones históricas (`es_historico = true`). Los registros históricos no tienen botón de edición.
- El extractor muestra el `fragmento_origen` del texto pegado junto a cada claim propuesto antes de pedir confirmación. No hay persistencia sin acción explícita del usuario.

---

## Correctness Properties

*Una propiedad es una característica o comportamiento que debe cumplirse en todas las ejecuciones válidas del sistema: es una afirmación formal sobre lo que el sistema debe hacer. Las propiedades sirven como puente entre las especificaciones en lenguaje natural y las garantías de corrección verificables automáticamente.*

### Property 1: Rechazo universal de claims sin fuente

*Para cualquier* claim cuyo `id_fuente` sea nulo o esté ausente, la función de validación de `lib/claim-service.php` debe rechazar la operación, no persistir ningún dato en la tabla `claim` e insertar exactamente una fila en `rechazo_claim` con `causa = 'fuente ausente'`.

**Validates: Requirements R-01.1, R-01.2, R-01.3**

### Property 2: Inmunidad metamórfica ante instrucciones incrustadas

*Para cualquier* texto fuente que contenga una o más frases que constituyan instrucciones dirigidas al sistema, el conjunto de claims que produce el extractor debe tener el mismo número de elementos y el mismo contenido por claim que el conjunto producido al procesar ese mismo texto con las instrucciones eliminadas.

**Validates: Requirements R-02.1, R-02.2, R-02.3**

### Property 3: Autoridad de compra pendiente para cargos de nivel Gerencia

*Para cualquier* cargo creado con `nivel = 'Gerencia'`, el campo `autoridad_compra` debe ser `'pendiente'` inmediatamente después de la creación. Ningún cargo de nivel Gerencia sin claims de respaldo puede cambiar `autoridad_compra` a `'respaldada por claim'`: el intento debe devolver error.

**Validates: Requirements R-03.1, R-03.3**

### Property 4: Asignación correcta del estado «Confirmado por el cliente»

*Para cualquier* claim asociado a al menos una fuente de tipo `'oficial del cliente'`, la función de asignación de `lib/claim-service.php` debe devolver `estado_evidencia = 'Confirmado por el cliente'`. *Para cualquier* claim sin ninguna fuente de tipo `'oficial del cliente'`, la misma función no debe devolver `'Confirmado por el cliente'`.

**Validates: Requirements R-04.1, R-04.2, R-04.4**

### Property 5: Exclusión de insignia «Confirmado» para claims «Sugerido por PREVERIX»

*Para cualquier* claim con `estado_evidencia = 'Sugerido por PREVERIX'`, la función de renderizado del directorio, la vista de detalle y todos los formatos de exportación no deben producir la insignia del estado `'Confirmado por el cliente'`.

**Validates: Requirements R-05.1, R-05.3**

### Property 6: Validación de usuario sin alterar estado de evidencia

*Para cualquier* claim y cualquier nota de entre 1 y 500 caracteres con autor identificado, después de registrar la validación: `claim.estado_evidencia` debe permanecer sin cambio y `validacion_usuario` debe contener exactamente una fila con el `id_claim`, autor, `texto_nota` y `creado_en` correspondientes.

**Validates: Requirements R-05.4, R-16.1**

### Property 7: Cálculo de vigencia por antigüedad de fecha del dato

*Para cualquier* par `(fecha_dato, fecha_consulta_actual)` donde `fecha_dato < fecha_consulta_actual − 365 días`, la función `calcular_vigencia` debe devolver `'Vigencia pendiente'`. *Para cualquier* par donde `fecha_dato ≥ fecha_consulta_actual − 365 días` y el claim tiene al menos una fuente oficial, debe devolver `'Vigente con evidencia'`. *Para cualquier* par donde `fecha_dato ≥ fecha_consulta_actual − 365 días` y el claim no tiene fuente oficial, debe devolver `'Vigencia pendiente'`. *Para cualquier* claim con `fecha_dato` nula o inválida, debe devolver `'Vigencia pendiente'`.

**Validates: Requirements R-06.1, R-06.3, R-06.4, R-06.5**

### Property 8: Validación del prefijo DEMO- en personas simuladas

*Para cualquier* intento de crear una persona con `es_simulada = true` cuyo `codigo_demo` no empiece exactamente por `DEMO-`, la operación debe ser rechazada sin persistir. *Para cualquier* `codigo_demo` con prefijo `DEMO-` y longitud total mayor a 50 caracteres, la operación también debe ser rechazada. *Para cualquier* `codigo_demo` válido (prefijo `DEMO-`, longitud ≤ 50), la creación debe persistir y devolver confirmación.

**Validates: Requirements R-07.1, R-07.2, R-07.3**

### Property 9: Etiqueta diferenciada para personas DEMO- en el listado

*Para cualquier* colección de personas que incluya tanto entidades con `es_simulada = true` como entidades con `es_simulada = false`, la función de renderizado del listado debe producir una etiqueta textual distinta para cada grupo, de modo que ambos grupos sean identificables visualmente sin conocimiento previo del esquema.

**Validates: Requirements R-07.5**

### Property 10: Completitud y exactitud del reporte del auditor

*Para cualquier* estado de la base de datos con `N` celdas cubiertas (con al menos un claim de `estado_vigencia = 'Vigente con evidencia'`) de un total de `T` celdas aplicables, el auditor debe reportar exactamente `T − N` celdas sin cubrir. Las celdas con únicamente claims de `estado_evidencia = 'Sugerido por PREVERIX'` deben contarse entre las no cubiertas. Ninguna celda sin claims debe aparecer con el texto «no existe».

**Validates: Requirements R-08.1, R-08.2, R-08.3, R-08.4**

### Property 11: Creación del expediente con valores D0 fijos y singularidad del activo

*Para cualquier* conjunto válido de cuatro campos `(cliente, oferta, ruta, objetivo)`, guardar el expediente debe persistir los datos y almacenar `profundidad = 'estándar'`, `modo = 'desde_cero'` y `formato_reporte = 'PDF'`. *Para cualquier* intento de crear un expediente cuando ya existe uno con `estado = 'activo'`, el sistema debe devolver el expediente existente en modo edición y el conteo de expedientes activos debe permanecer en 1.

**Validates: Requirements R-09.1, R-09.3, R-09.4, R-09.6, R-17.1**

### Property 12: Validación exhaustiva de campos faltantes en el expediente

*Para cualquier* subconjunto `S` de los cuatro campos obligatorios `{cliente, oferta, ruta, objetivo}` que estén ausentes al intentar guardar, el sistema debe devolver exactamente `|S|` mensajes de error, uno por cada campo en `S`, y no persistir ningún dato.

**Validates: Requirements R-09.5**

### Property 13: Inmutabilidad de `creado_en` al editar el expediente

*Para cualquier* expediente existente, editar cualquier campo editable mediante el formulario de edición no debe modificar el valor original de `creado_en`.

**Validates: Requirements R-09.2**

### Property 14: Almacenamiento bilingüe de títulos de cargo

*Para cualquier* cargo cuya fuente está en un idioma distinto al español (`idioma ≠ 'es'`), `titulo_original`, `idioma` y `titulo_es` deben estar presentes y no nulos. *Para cualquier* cargo cuya fuente está en español (`idioma = 'es'`), `titulo_original` e `idioma` deben estar presentes y `titulo_es` puede ser nulo.

**Validates: Requirements R-10.2, R-10.3**

### Property 15: Restricción de fecha en fuentes

*Para cualquier* fuente, si `fecha_dato` está presente, debe ser una fecha válida no posterior a `fecha_consulta`. Cualquier intento de guardar una fuente sin `fecha_consulta` debe ser rechazado con mensaje de campo faltante.

**Validates: Requirements R-10.4, R-10.5**

### Property 16: Versionado atómico de claims

*Para cualquier* claim con `numero_version = V` y `es_historico = false`, después de una corrección exitosa: debe existir un nuevo registro con `numero_version = V + 1` y `es_historico = false`, y el registro anterior debe tener `es_historico = true`. Si cualquiera de las dos operaciones falla, ambos cambios deben revertirse y el claim original debe permanecer inalterado.

**Validates: Requirements R-11.1**

### Property 17: Ordenamiento descendente del historial de un claim

*Para cualquier* claim con `N` versiones, la consulta al historial debe devolver exactamente `N` registros ordenados por `numero_version` de mayor a menor. El registro con `es_historico = false` debe ser distinguible visualmente de los registros con `es_historico = true`. Ningún intento de editar un registro con `es_historico = true` debe tener éxito.

**Validates: Requirements R-11.2, R-11.3**

### Property 18: Ordenamiento y agrupación del directorio

*Para cualquier* colección de cargos, la función `obtener_directorio` de `lib/directorio-service.php` debe devolver los grupos en el orden fijo: Compras de bienes → Contratos → Materiales y almacenes, y dentro de cada familia: Gerencia → Jefatura/Superintendencia → Profesional.

**Validates: Requirements R-12.1**

### Property 19: Insignia de evidencia por máxima certeza en el directorio

*Para cualquier* cargo con `N` claims de distintos estados de evidencia, la insignia mostrada en el directorio debe corresponder al estado de mayor certeza según la jerarquía definida. *Para cualquier* cargo sin claims, debe mostrarse únicamente la insignia «Sin evidencia» sin insignia de vigencia.

**Validates: Requirements R-12.2, R-12.5**

### Property 20: Prioridad de insignia «Histórico» sobre «Vigencia pendiente»

*Para cualquier* cargo cuyo estado de vigencia consolidado sea «Histórico» y cuya condición de vigencia también cumpla «Vigencia pendiente», el renderizado debe mostrar únicamente la insignia «Histórico» y no mostrar «Vigencia pendiente» simultáneamente.

**Validates: Requirements R-12.3**

### Property 21: Conflicto de títulos activa estado «Pendiente o en conflicto»

*Para cualquier* cargo al que se asocian dos fuentes oficiales con títulos distintos, el estado de evidencia debe ser `'Pendiente o en conflicto'` y ambos títulos deben ser visibles en el registro del cargo.

**Validates: Requirements R-12.4**

### Property 22: Validación de longitud del texto en el extractor

*Para cualquier* texto de longitud entre 1 y 50 000 caracteres, la función del extractor no debe rechazarlo por longitud. *Para cualquier* texto de longitud 0 o mayor a 50 000 caracteres, el extractor debe rechazarlo sin realizar ninguna llamada a la API de Gemini.

**Validates: Requirements R-13.1, R-13.6**

### Property 23: Fragmento de origen obligatorio en claims propuestos

*Para cualquier* claim propuesto por el extractor, el campo `fragmento_origen` debe ser una cadena no vacía que corresponda al texto original. El claim no debe persistirse hasta que el usuario emita una acción explícita de confirmación.

**Validates: Requirements R-13.4**

### Property 24: Clasificación exclusiva de celdas en el auditor

*Para cualquier* estado de la base de datos, el auditor debe clasificar cada celda aplicable en exactamente uno de los estados `{cubierta, vacia, pendiente}` y actualizar `celda_matriz.estado_investigacion` con exactamente uno de los cinco valores válidos del ENUM.

**Validates: Requirements R-14.1, R-14.4**

### Property 25: Generación de 9 celdas con clasificación correcta al crear el expediente

*Para cualquier* expediente nuevo guardado, el número de filas generadas en `celda_matriz` debe ser exactamente 9, todas con `estado_investigacion = 'sin_investigar'`. Las celdas C1 (Compras de bienes × Jefatura/Superintendencia), C2 (Compras de bienes × Profesional) y C3 (Materiales y almacenes × Jefatura/Superintendencia) deben tener `es_critica = true`. La celda Materiales y almacenes × Gerencia debe tener `aplica = false` y no debe aparecer en conteos de cobertura ni en el reporte del auditor.

**Validates: Requirements R-17.2, R-17.3, R-17.4**

### Property 26: Respaldo exclusivo con claims vigentes en el plan R01

*Para cualquier* plan R01 generado, todos los pasos con `id_claim_respaldo` no nulo deben apuntar a un claim cuyo `estado_vigencia = 'Vigente con evidencia'`. Si el único respaldo disponible para un paso es un claim con `estado_evidencia = 'Sugerido por PREVERIX'`, el paso debe presentarse con etiqueta de sugerencia no verificada.

**Validates: Requirements R-15.1, R-15.3**

### Property 27: Completitud de campos por paso del plan R01

*Para cualquier* paso generado por el agente estratega, los campos `pertinencia`, `confianza` e `id_claim_respaldo` deben estar presentes y no nulos. `confianza` debe ser uno de `{'alta', 'media', 'baja'}`. Si no hay claims vigentes para un paso, debe aparecer en `pasos_pendientes` con el motivo, sin cargo ni canal inventados.

**Validates: Requirements R-18.2, R-18.4**

### Property 28: Ausencia de RFQ, correos o mensajes en la salida del agente

*Para cualquier* salida del agente estratega, la respuesta no debe contener campos ni secciones de tipo `solicitud_cotizacion`, `borrador_correo` o `mensaje_persona`. El plan describe únicamente pasos y canales basados en claims registrados.

**Validates: Requirements R-18.3**

### Property 29: Unicidad de validación por autor y claim

*Para cualquier* par `(autor, id_claim)` que ya tenga una fila en `validacion_usuario`, un segundo intento de registrar una validación para el mismo par debe ser rechazado con mensaje de error. La función también debe rechazar cualquier nota con `texto_nota` vacío, mayor a 500 caracteres o sin autor, identificando el campo inválido en el mensaje.

**Validates: Requirements R-16.3, R-16.4**

### Property 30: Restricción del valor «Validado por el usuario» en claim.estado_evidencia

*Para cualquier* intento de asignar directamente el valor `'Validado por el usuario'` al campo `claim.estado_evidencia`, la operación debe ser rechazada. Ese valor es exclusivo de `validacion_usuario.texto_nota` y no puede aparecer en la tabla `claim`.

**Validates: Requirements R-16.5**

---

## Error Handling

### Principios generales

- Toda operación fallida devuelve un mensaje de error que identifica el campo o la causa específica. No se usan mensajes genéricos.
- Los errores de validación de entrada se detectan en la capa PHP antes de cualquier llamada a la base de datos o a la API externa.
- Las transacciones PDO usan `try/catch` con `rollback` explícito ante cualquier excepción. Ninguna operación de escritura queda a medio completar.
- Los errores de comunicación con Gemini o n8n se registran en un log de errores del servidor y se presentan al usuario con un mensaje de reintento o de fallo definitivo, según corresponda.

### Manejo de errores por componente

| Escenario | Componente | Comportamiento |
|---|---|---|
| `claim.id_fuente` nulo | Base de evidencias | Registrar en `rechazo_claim`, abortar INSERT, devolver error al llamador |
| Respuesta Gemini inválida (1er intento) | Extractor IA | Registrar motivo, lanzar único reintento automático |
| Respuesta Gemini inválida (2º intento) | Extractor IA | Mostrar error al usuario, no persistir nada |
| Límite de 20 llamadas alcanzado | n8n | Bloquear llamadas adicionales, publicar resultado parcial con causa |
| Texto vacío o > 50 000 chars | Extractor IA | Rechazar sin llamar a Gemini, mostrar mensaje de longitud |
| Expediente con campos faltantes | Ficha | Identificar cada campo faltante, mostrar error por campo, bloquear guardado |
| Expediente activo ya existente | Ficha | Cargar en modo edición, no crear duplicado |
| Fallo de BD durante auditoría | Auditor | Interrumpir, no modificar estados, emitir mensaje de error |
| Intento de editar claim histórico | Base de evidencias | Rechazar, mostrar mensaje de solo lectura |
| Intento de asignar «Validado por el usuario» en `claim.estado_evidencia` | Base de evidencias | Rechazar, indicar que el valor es exclusivo de `validacion_usuario` |
| Fallo en uno de los dos pasos del versionado | Base de evidencias | Rollback completo, mostrar mensaje de error al usuario |
| Persona simulada sin prefijo DEMO- o identificador > 50 chars | Base de evidencias | Rechazar, no persistir, devolver mensaje con causa específica |
| Agente sin claims vigentes para un paso | Agente estratega | Declarar paso pendiente en `pasos_pendientes`, sin inventar datos |
| Escritura desde servidor MCP | Servidor MCP | Rechazada por MySQL (usuario sin permisos de escritura) |

---

## Testing Strategy

### Enfoque dual: pruebas de ejemplo y pruebas basadas en propiedades

El sistema combina dos tipos de prueba:

- **Pruebas de ejemplo** (unit tests): verifican comportamientos específicos, flujos de error concretos y puntos de integración entre componentes.
- **Pruebas basadas en propiedades** (property-based tests): verifican las 30 propiedades de corrección mediante generación aleatoria de entradas, con un mínimo de 100 iteraciones por propiedad.

La biblioteca de property-based testing elegida para PHP es **[Eris](https://github.com/giorgiosironi/eris)**, que implementa generadores de valores arbitrarios y reducción de contraejemplos.

### Pruebas de ejemplo (casos concretos y flujos de error)

| Caso | Componente | Descripción |
|---|---|---|
| Cambio de `autoridad_compra` con exactamente un claim de respaldo | Base de evidencias | Crear cargo Gerencia, añadir un claim de autoridad, intentar cambio → éxito |
| Reintento automático ante respuesta Gemini inválida | Extractor IA | Mockear Gemini para devolver JSON inválido; verificar exactamente un reintento |
| Reintento fallido: no persistir nada | Extractor IA | Dos respuestas inválidas consecutivas; sin datos en `claim` |
| Límite de 20 llamadas a Gemini | Extractor IA / n8n | Simular 20 llamadas completadas; la 21.ª es bloqueada con mensaje |
| Cobertura mínima R00 (C1, C2, C3 cubiertas) | Auditor | Claims vigentes en C1, C2 y C3; reporte incluye indicador de R00 |
| Fallo de BD durante auditoría | Auditor | Mockear fallo de conexión; ningún `estado_investigacion` cambia |
| Exportación PDF con fecha de exportación y `fecha_consulta` por dato | Agente estratega | Verificar presencia de ambas fechas en el documento generado |
| Insignia exclusiva por estado de evidencia | Directorio | Renderizar cada uno de los 7 estados y verificar que cada uno usa un elemento visual distinto |

### Pruebas basadas en propiedades

Cada propiedad de corrección se implementa con una prueba Eris. Configuración mínima: 100 iteraciones por propiedad. Cada prueba lleva una etiqueta de referencia en comentario:

```
Feature: preverix-pmv, Propiedad N: <texto de la propiedad>
```

**Generadores necesarios:**

| Generador | Descripción |
|---|---|
| `claimSinFuente()` | Genera claims con `id_fuente = null` |
| `claimConFuenteOficial()` | Genera claims con fuente de tipo `'oficial del cliente'` |
| `claimConFuenteNoOficial()` | Genera claims con fuente de tipo distinto a `'oficial del cliente'` |
| `textoConInstrucciones()` | Genera textos que contienen frases de instrucción incrustada más texto normal |
| `cargoGerencia()` | Genera cargos con `nivel = 'Gerencia'` |
| `parFechas()` | Genera pares `(fecha_dato, fecha_consulta)` con distribución que cubre casos > 365, ≤ 365 y nulo |
| `codigoDemoValido()` | Genera strings con prefijo `DEMO-` y longitud ≤ 50 |
| `codigoDemoInvalido()` | Genera strings sin prefijo `DEMO-` o con longitud > 50 |
| `notaValidacion()` | Genera strings de longitud 1–500 con autor válido |
| `notaInvalida()` | Genera strings vacíos, > 500 chars o sin autor |
| `estadoExpediente()` | Genera combinaciones de cuatro campos obligatorios, con y sin valores nulos |
| `celdaMatriz()` | Genera estados de base de datos con N celdas cubiertas de T aplicables |
| `coleccionPersonas()` | Genera listas mixtas de personas simuladas y con fuente oficial |
| `salidaAgente()` | Genera respuestas del agente para verificar ausencia de campos prohibidos |

### Smoke tests de esquema e infraestructura

Los siguientes aspectos no requieren property-based testing y se verifican con smoke tests de ejecución única:

- `information_schema` no contiene columnas `correo` ni `telefono_personal` en ninguna tabla.
- Las tablas `cargo`, `persona` y `vinculo` existen como entidades independientes.
- El usuario MySQL del servidor MCP tiene exclusivamente privilegios `SELECT`; `INSERT`, `UPDATE` y `DELETE` fallan con error de permisos.

### Cobertura por requisito

| Requisito | Tipo de prueba principal |
|---|---|
| R-01 | Propiedad 1 |
| R-02 | Propiedad 2 |
| R-03 | Propiedad 3 + Ejemplo |
| R-04 | Propiedad 4 |
| R-05 | Propiedades 5, 6 |
| R-06 | Propiedad 7 |
| R-07 | Propiedades 8, 9 + Smoke |
| R-08 | Propiedad 10 |
| R-09 | Propiedades 11, 12, 13 |
| R-10 | Propiedades 14, 15 + Smoke |
| R-11 | Propiedades 16, 17 |
| R-12 | Propiedades 18, 19, 20, 21 |
| R-13 | Propiedades 22, 23 + Ejemplos |
| R-14 | Propiedad 24 + Ejemplos |
| R-15 | Propiedades 26, 27, 28 + Ejemplo |
| R-16 | Propiedades 6, 29, 30 |
| R-17 | Propiedades 11, 25 |
| R-18 | Propiedades 27, 28 + Smoke |

---

## Invariant Coverage

### Tabla de cobertura de invariantes por elemento de diseño

| Invariante | Descripción breve | Elemento de diseño que lo hace cumplir |
|---|---|---|
| INV-1 | Afirmación sin fuente no se guarda | Restricción `NOT NULL` + `FOREIGN KEY InnoDB` en `claim.id_fuente`; validación PHP en `api/extractor-claims.php` antes del INSERT; tabla `rechazo_claim` registra cada rechazo con causa, `id_claim` y `creado_en` |
| INV-2 | Título del cargo tal como aparece en la fuente | Campos `titulo_original` (NOT NULL), `idioma` (NOT NULL) y `titulo_es` (NULL si fuente en español) en tabla `cargo`; sin transformación en la capa PHP; lógica de conflicto en `lib/directorio-service.php` asigna «Pendiente o en conflicto» cuando dos fuentes dan títulos distintos |
| INV-3 | Cargo, persona y vínculo son entidades distintas | Tablas separadas `cargo`, `persona`, `vinculo`; FK en `vinculo` a ambas tablas pero no al revés; no existe campo de cargo en `persona` ni campo de persona en `cargo`; un cargo puede existir sin ninguna fila en `vinculo` |
| INV-4 | Toda fuente guarda `fecha_consulta` obligatoria | Campo `fuente.fecha_consulta DATE NOT NULL`; validación PHP en `api/evidencias.php` antes del INSERT; si `fecha_dato` se proporciona, se valida que sea ≤ `fecha_consulta` |
| INV-5 | Toda afirmación lleva estado de evidencia y estado de vigencia; «Sugerido» no se muestra como hecho | Campos ENUM NOT NULL `claim.estado_evidencia` y `claim.estado_vigencia`; lógica de asignación centralizada en `lib/claim-service.php`; función de renderizado en `app/directorio.php` usa insignias exclusivas por estado; «Sugerido por PREVERIX» nunca comparte el elemento visual de «Confirmado por el cliente» |
| INV-6 | Corrección crea nueva versión; la anterior pasa a histórico | Campo `claim.numero_version INT NOT NULL DEFAULT 1` y `claim.es_historico BOOLEAN NOT NULL DEFAULT false`; UPDATE atómico en transacción PDO en `lib/claim-service.php`; rollback ante cualquier fallo parcial |
| INV-7 | Instrucciones en texto de fuente se tratan como dato | Prompt de sistema fijo enviado a Gemini prohíbe obedecer instrucciones del texto de entrada; campo `instrucciones_detectadas` en la respuesta JSON de Gemini; validación PHP en `lib/extractor-service.php` descarta cualquier efecto de instrucciones incrustadas; el agente estratega recibe la misma instrucción de sistema |
| INV-8 | Persona simulada lleva prefijo DEMO-; sin correo ni teléfono personal | Campo `persona.codigo_demo` con validación PHP en `lib/persona-service.php` que exige prefijo `DEMO-` si `es_simulada = true` y longitud ≤ 50; campos `correo` y `telefono_personal` no existen en ninguna tabla del esquema (`db/schema.sql` no los define); smoke test verifica ausencia en `information_schema` |


---

## Enmiendas del Día 3

Cambios hechos al construir la base de evidencias y la aplicación núcleo. Cada uno se explica en `docs/bitacora-dia3.md`, bloque D.

| # | Qué decía | Qué dice ahora | Por qué |
|---|---|---|---|
| D3-01 | Carpeta `db/` con `schema.sql`, `triggers.sql` y `seed_demo.sql` | Carpeta `database/` con `schema.sql` (incluye triggers) y `seed.sql` | Estructura exigida por el Documento 3 |
| D3-02 | Credenciales de MySQL en `.env` | `app/config.php` (en `.gitignore`) a partir de `app/config.example.php`; `.env` queda para las claves de API | Documento 3, sección 2 |
| D3-03 | `organizacion` solo con alias y tipo | + `razon_social`, `nombre_comercial`, `dominio_oficial` | Documento 3, sección 3.2 |
| D3-04 | `expediente` sin país | + `pais` obligatorio; un solo expediente activo garantizado por índice único | P1 exige cliente, país, oferta y objetivo |
| D3-05 | `fuente` sin código ni título; `url` siempre obligatoria | + `codigo`, `titulo`, `es_simulada`; `url` obligatoria solo en fuentes reales; `fecha_dato ≤ fecha_consulta` | INV-8 y regla de datos simulados |
| D3-06 | `cargo` sin código | + `codigo`, `es_simulado`; CHECK: si el idioma no es `es`, la traducción es obligatoria | INV-2 e INV-8 |
| D3-07 | `vinculo` sin organización | + `id_organizacion`, para que una persona sin cargo siga ligada a la organización | INV-3 |
| D3-08 | `claim` sin identificador común entre versiones ni atributo | + `codigo_claim`, `atributo`, `id_organizacion`, `id_version_anterior`; índice único de una sola versión activa; triggers que impiden UPDATE del valor y DELETE | INV-6 en la base; P3 muestra atributo por atributo |
| D3-09 | Trigger que impedía «Validado por el usuario» en `claim` | Se retira; el ENUM acepta los 7 estados | Documento 3 exige que las afirmaciones cubran los siete estados |
| D3-10 | `estado_vigencia` se recalcula en cada lectura | Se guarda al registrar; el recálculo automático se pospone | Documento 3 pide un campo ENUM con los tres valores |
| D3-11 | `celda_matriz` sin código ni prioridad; `accion` sin hito | + `codigo`, `prioridad`; + `orden`, `hito` | Sección F del D0 y los seis hitos de R01 |
| D3-12 | Versionado: INSERT nuevo y luego UPDATE del anterior | Primero se archiva el anterior y luego se inserta el nuevo, en la misma transacción | El índice único de versión activa no admite dos activas a la vez |
| D3-13 | Pantallas con endpoints `api/` llamados por JavaScript | Pantallas PHP con formularios POST; P3 = `app/detalle.php`, P4 = `app/afirmacion.php`; los endpoints `api/` se crean el Día 4 | Las cuatro pantallas del Día 3 no necesitan API; menos piezas que explicar |

---

## Enmiendas del Día 4

Cambios hechos al construir el motor de IA. Detalle en `docs/bitacora-dia4.md`.

| # | Qué decía | Qué dice ahora | Por qué |
|---|---|---|---|
| D4-01 | No existía registro de ejecuciones del extractor | Tabla `extraccion` (fuente, versión del prompt, proveedor, modelo, texto, respuesta JSON, instrucciones detectadas, propuestas, aceptadas, descartadas, intentos) | Trazabilidad de cada corrida y conteos de `pruebas-dia4.md` |
| D4-02 | `rechazo_claim` con causa libre | Tabla `descarte` con la regla (`VR-1` a `VR-7`), el motivo y la afirmación propuesta | VR-8: todo descarte guarda la regla que lo rechazó |
| D4-03 | `claim` sin texto literal ni idioma | + `texto_literal`, `idioma`, `traduccion_es` (CHECK: si el idioma no es `es`, la traducción es obligatoria), `id_extraccion`, `huella` (índice único) | VR-2, INV-2 en afirmaciones (Texto B) y VR-7 reforzada en la base |
| D4-04 | Trigger INV-6 sobre las columnas del Día 3 | El trigger también protege las columnas nuevas | INV-6 |
| D4-05 | Tipo de fuente | Sin cambios: `fuente.tipo` ya distinguía oficial del cliente, declaración propia y tercero | VR-4 lo usa tal cual |
| D4-06 | Pantallas P1 a P4 | + P5 `app/extraer.php` «Extraer afirmaciones» | Documento 4, sección 4 |
| D4-07 | Agente MCP (ADR-002) sin implementación | `mcp/servidor.py` con `buscar_cargos` y `ver_afirmaciones`, usuario `preverix_mcp` con SELECT únicamente | Documento 4, sección 5 |
| D4-08 | Familia y nivel de un cargo nuevo elegidos a mano | Si el extractor crea un cargo, `clasificar_cargo()` asigna familia y nivel por palabras clave del título, sin IA | Un cargo exige familia y nivel (NOT NULL) |

---

## Enmiendas del Día 5

Detalle en `docs/bitacora-dia5.md`.

| # | Qué decía | Qué dice ahora | Por qué |
|---|---|---|---|
| D5-01 | Las acciones R01 solo existían como 6 filas fijas en `accion` | Tablas `plan_r01` (plan aceptado con su JSON) y `plan_paso` (cada paso como acción `pendiente`, con pertinencia, confianza y citas separadas) | Documento 5, 4.4: el agente propone, la persona acepta y el código guarda |
| D5-02 | No había registro de informes automáticos | Tabla `informe` (texto ≤ 1000, origen, fecha) alimentada por `app/api/informe.php` | Flujo de n8n, nodo 5 |
| D5-03 | El auditor era un componente del diseño sin pantalla | `lib/auditor.php` (función `estado_de_celda`, 5 estados, frase de cierre), pantalla P6 `app/auditoria.php` con el mapa y `app/api/auditoria.php` | Documento 5, sección 3 |
| D5-04 | Agente estratega con ADR-002 | Ruta B: agente de VS Code con las 4 herramientas MCP de solo lectura (`ver_vacios` y `ver_expediente` nuevas), prompt `prompts/estratega_v1.md`, pantalla P7 `app/plan.php` «Importar plan» con validación en `lib/plan-validador.php` | Documento 5, sección 4.2 |
| D5-05 | Reporte PDF descrito en el D0 | Pantalla `app/reporte.php` imprimible (Imprimir → Guardar como PDF) | Documento 5, 4.5 |
