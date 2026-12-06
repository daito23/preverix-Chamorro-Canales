# Bitácora del Día 3 · Base de evidencias y aplicación núcleo

**Autora:** Chamorro Canales Dafne (trabajo individual)
**Fecha:** 2026-12-06
**Producto:** base de datos con datos semilla (`database/`) y aplicación web de cuatro pantallas (`app/`, `lib/`), sin IA dentro del producto.

> Nota de la autora: los bloques A y B se deben revisar antes del commit. El bloque B tiene que quedar **en mis propias palabras**; lo que no pueda explicar no está terminado.

---

## A. Prompts

| # | Herramienta | Prompt literal | Qué se obtuvo |
|---|---|---|---|
| 1 | Claude (claude.ai, agente con acceso de lectura al repositorio) | «@Reto_PREVERIX_-_Documento_3_-_Dia_3_Base_de_evidencias_y_aplicacion.docx para que puedas hacer el dia 3 , de que trata y que neccesitas» | Resumen del Día 3 y lista de insumos necesarios. |
| 2 | Claude (mismo agente) | «estan en mi repositorio https://github.com/daito23/preverix-Chamorro-Canales/settings puedes colnarlo en visual estudio? y hacer el dia 3» | Lectura de `design.md`, `tasks.md`, `reglas-preverix.md` y el D0; generación de `schema.sql`, `seed.sql`, las cuatro pantallas, esta bitácora y el README. |

**Instrucciones que siguió el agente** (equivalentes a los prompts 1 a 4 de la sección 6 del Documento 3):

1. **Esquema.** Prompt base de la sección 6, completado con la tabla de la sección 3.1: «Lee `.kiro/specs/preverix-pmv/design.md` y `.kiro/steering/reglas-preverix.md`. Genera `database/schema.sql` para MySQL sobre XAMPP con las entidades del diseño. Haz cumplir en la base, con restricciones, INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 e INV-8 […]. No agregues tablas ni campos que no estén en el diseño». Los campos que faltaban en el diseño se declararon como enmiendas (bloque D).
2. **Datos semilla.** Mínimos de la sección 3.2 y regla de la sección 3.3. Los datos reales de la organización salen de las tres fuentes oficiales del bloque E; todo lo demás es DEMO-.
3. **Aplicación.** Una pantalla a la vez (P1, P2, P3, P4), con PDO, sentencias preparadas, credenciales fuera del repositorio y sin frameworks. Al terminar, el agente indicó dónde se cumple cada invariante (tabla de abajo).
4. **Revisión.** El agente intentó romper cada invariante con SQL directo y desde los formularios (archivo `database/pruebas-invariantes.sql` y pruebas V1 a V5). Todas las inserciones inválidas fueron rechazadas por la base.

**Dónde se hace cumplir cada invariante**

| Invariante | En la base (`database/schema.sql`) | En la aplicación |
|---|---|---|
| INV-1 | `claim.id_fuente INT NOT NULL` + `fk_claim_fuente` | `validar_claim()` en `lib/claim-service.php`; P4 registra el rechazo en `rechazo_claim` |
| INV-2 | `cargo.titulo_original`, `idioma`, `titulo_es` (nulo) + `ck_cargo_traduccion` | P3 muestra título original y traducción en filas distintas |
| INV-3 | Tablas `cargo`, `persona`, `vinculo`; `vinculo.id_cargo` admite nulo; `persona` sin campo de cargo | P2 muestra «Sin titular» y «Sin cargo conocido» |
| INV-4 | `fuente.fecha_consulta DATE NOT NULL`, `fecha_dato DATE NULL`, `ck_fuente_fechas` | P3 muestra las dos fechas |
| INV-5 | ENUM de 7 y de 3 valores + `ck_claim_evidencia`, `ck_claim_vigencia` | Listas cerradas en P4; estilo punteado y en cursiva para «Sugerido por PREVERIX» |
| INV-6 | `numero_version`, `es_historico`, índice único `uq_claim_activa`, triggers `trg_claim_no_sobrescribir` y `trg_claim_no_borrar` | `corregir_claim()`: transacción que archiva y luego inserta |
| INV-8 | `ck_persona_demo`, `ck_cargo_demo`, `ck_fuente_demo`; ninguna columna de correo ni teléfono | Etiqueta «Simulado» en P2, P3 y P4 |

---

## B. Tres explicaciones

*(Borrador para reescribir con mis palabras antes de entregar.)*

### B1. La afirmación sin fuente no entra (INV-1)

```sql
id_fuente  INT  NOT NULL,
...
CONSTRAINT fk_claim_fuente FOREIGN KEY (id_fuente) REFERENCES fuente(id) ON DELETE RESTRICT,
```

**Qué hace:** `NOT NULL` obliga a que toda fila de `claim` tenga una fuente; la clave foránea obliga a que esa fuente exista de verdad en la tabla `fuente`. `ON DELETE RESTRICT` impide borrar una fuente que todavía respalda afirmaciones.
**Qué invariante cumple:** INV-1. Aunque alguien salte el formulario y escriba un `INSERT` en phpMyAdmin, MySQL responde `#1048 Column 'id_fuente' cannot be null` (o `#1452` si la fuente no existe) y la afirmación no se guarda.

### B2. Corregir no es sobrescribir (INV-6)

```php
$pdo->beginTransaction();
$pdo->prepare('UPDATE claim SET es_historico = 1 WHERE id = :id')->execute([':id' => $id_actual]);
$pdo->prepare('INSERT INTO claim (..., numero_version, es_historico, id_version_anterior) VALUES (..., :version, 0, :anterior)')
    ->execute([... ':version' => $anterior['numero_version'] + 1, ':anterior' => $id_actual]);
$pdo->commit();   // si algo falla: rollBack() y la versión original queda intacta
```

```sql
CREATE TRIGGER trg_claim_no_sobrescribir BEFORE UPDATE ON claim FOR EACH ROW
BEGIN
    IF NOT (OLD.es_historico = 0 AND NEW.es_historico = 1) THEN SIGNAL SQLSTATE '45000' ...; END IF;
    ...
END
```

**Qué hace:** la función `corregir_claim()` archiva la versión actual y crea una fila nueva con el número de versión siguiente, todo en una transacción. El trigger de la base solo permite un tipo de `UPDATE`: pasar una versión de vigente a histórica; cualquier cambio del texto, la fuente o el estado se rechaza. Además, el índice único `uq_claim_activa` impide que una misma afirmación tenga dos versiones vigentes.
**Qué invariante cumple:** INV-6. En P3 se ve la versión 2 como vigente y la 1 como histórica; nunca se pierde el valor anterior.

### B3. Lo simulado se identifica siempre (INV-8)

```sql
CONSTRAINT ck_persona_demo CHECK (es_simulada = 0 OR CAST(codigo_demo AS BINARY) LIKE 'DEMO-%')
```

**Qué hace:** si una persona está marcada como simulada, su código tiene que empezar exactamente por `DEMO-` (en mayúsculas: `CAST(... AS BINARY)` hace la comparación sensible a mayúsculas). La misma regla existe para cargos (`ck_cargo_demo`) y fuentes (`ck_fuente_demo`). Ninguna tabla tiene columnas de correo o teléfono.
**Qué invariante cumple:** INV-8. Un `INSERT` de «Juan Pérez» como persona simulada falla con `CONSTRAINT ck_persona_demo failed`; la aplicación muestra la etiqueta «Simulado» junto a cada código DEMO-.

---

## C. Tareas de `tasks.md`

**Hechas hoy**

| Tarea | Resultado |
|---|---|
| 1.3 `.gitignore` | Se agregó `app/config.php` y `*.key` |
| 2 / 2.1 Esquema | `database/schema.sql`: 9 entidades + 2 registros auxiliares del diseño (`validacion_usuario`, `rechazo_claim`) |
| 4 / 4.1 Datos semilla | `database/seed.sql` con los mínimos del Documento 3 (más amplio que la tarea original) |
| 5 / 5.1 Conexión PDO | `lib/conexion.php` |
| 6 Punto de control | Esquema importa sin errores; conteos y pruebas de invariantes correctos |
| 7 / 7.1 Servicio del expediente | `lib/expediente-service.php` (crea las 9 celdas en la misma transacción) |
| 9 / 9.1 Pantalla de la ficha | `app/ficha-expediente.php` (P1) |
| 10 Punto de control | Un error por cada campo vacío; 9 celdas al crear |
| 12.1 Servicio de claims | `lib/claim-service.php`: validar, registrar, corregir con versión, historial |
| 18 / 18.1 Pantalla del directorio | `app/directorio.php` (P2) |
| — | P3 `app/detalle.php` y P4 `app/afirmacion.php` (pedidas por el Documento 3) |

**Pendientes**

- 1.1 carpetas `mcp_server/`, `n8n/` y 1.2 `.env.example`: se crean el Día 4 con la IA.
- 8, 13, 17 endpoints `api/`: Día 4 (enmienda D3-13).
- 11 servicios de fuente y persona separados; 14 pantallas de gestión, historial y validación (el historial ya se ve en P3).
- 16 servicio del directorio con vigencia recalculada (enmienda D3-10).
- Pruebas de propiedad marcadas con `*`.
- Grupos 5, 6 y 7 (extractor, auditor, agente estratega): Días 4 y 5.

**Descartadas**

- 3.1 trigger que impedía «Validado por el usuario» en `claim`: contradice el Documento 3, que exige afirmaciones en los siete estados (enmienda D3-09). En su lugar se crearon los triggers de INV-6.

---

## D. Enmiendas al diseño

Detalladas en `.kiro/specs/preverix-pmv/design.md`, sección «Enmiendas del Día 3». Resumen:

| # | Qué decía | Qué dice ahora | Por qué |
|---|---|---|---|
| D3-01 | `db/schema.sql`, `db/triggers.sql`, `db/seed_demo.sql` | `database/schema.sql` (con triggers) y `database/seed.sql` | Estructura del Documento 3 |
| D3-02 | Credenciales de la base en `.env` | `app/config.php` ignorado por git, con `app/config.example.php` | Documento 3, sección 2 |
| D3-03 | `organizacion` sin razón social ni dominio | + `razon_social`, `nombre_comercial`, `dominio_oficial` | Documento 3, sección 3.2 |
| D3-04 | `expediente` sin país | + `pais`; un solo expediente activo por índice único | P1 exige país |
| D3-05 | `fuente` sin código; `url` siempre obligatoria | + `codigo`, `titulo`, `es_simulada`; `url` obligatoria en fuentes reales | INV-8, regla de datos |
| D3-06 | `cargo` sin código | + `codigo`, `es_simulado`; traducción obligatoria si el idioma no es `es` | INV-2, INV-8 |
| D3-07 | `vinculo` sin organización | + `id_organizacion` | INV-3: persona sin cargo, ligada a la organización |
| D3-08 | `claim` sin código común entre versiones | + `codigo_claim`, `atributo`, `id_organizacion`, `id_version_anterior`; triggers anti-UPDATE y anti-DELETE | INV-6 en la base; P3 por atributo |
| D3-09 | Trigger contra «Validado por el usuario» | Retirado | Los siete estados deben existir en `claim` |
| D3-10 | Vigencia recalculada en cada lectura | Vigencia guardada; recálculo pospuesto | ENUM de tres valores exigido hoy |
| D3-11 | Matriz y acciones sin código, prioridad ni hito | + `codigo`, `prioridad`, `orden`, `hito` | D0 sección F y plan R01 |
| D3-12 | INSERT nuevo y luego UPDATE del anterior | Primero archiva, luego inserta (misma transacción) | Índice único de versión activa |
| D3-13 | Pantallas con endpoints `api/` | Formularios PHP con POST; `api/` en el Día 4 | Menos piezas para el núcleo |

---

## E. Fuentes oficiales

Consultadas el **2026-12-06**. Solo de estas fuentes salen datos reales; todo lo demás es DEMO-.

| Código | Fuente | Enlace | Dato tomado |
|---|---|---|---|
| F-OF-01 | Las Bambas · Proveedores · Registro para Proveedores (sitio oficial) | https://www.lasbambas.com/proveedores-registro-de-proveedores | Nombre comercial «Las Bambas»; canal oficial de registro de proveedores: formulario de tres pasos (datos de la empresa, contacto comercial, información adicional) que forma parte de la homologación (CL-0002 y hitos «registro», «categoría» y «evaluación» del plan R01). |
| F-OF-02 | Las Bambas Sustainability Report 2023, publicado en mmg.com (nov. 2024) | https://www.mmg.com/wp-content/uploads/2024/11/LAS-BAMBAS-REPORT-2023.pdf | Razón social «Minera Las Bambas S.A.» y su pertenencia a un joint venture (p. 16) (CL-0001). Como el dato tiene más de 12 meses, queda «Vigencia pendiente». |
| F-OF-03 | MMG · Operations · Las Bambas (sitio corporativo del operador) | https://www.mmg.com/operations/las-bambas/ | Consorcio MMG 62,5 %, Guoxin 22,5 %, CITIC Metal 15 %, con MMG como operador (CL-0003); alias en inglés; enlace al dominio oficial lasbambas.com. |

---

## Pruebas en vivo (resultado de la revisión)

| Prueba | Resultado obtenido |
|---|---|
| V1 | P4 sin fuente: «La fuente es obligatoria…» y no se guarda; se registra en `rechazo_claim`. En phpMyAdmin: `#1048 Column 'id_fuente' cannot be null`. Conteo de `claim` sin cambios. |
| V2 | P3 del cargo DEMO-C03: título original «Senior Buyer - Sourcing», idioma `en`, traducción «Comprador sénior - Abastecimiento» en filas distintas. |
| V3 | P2 con «Ocupación: cargos sin titular y personas sin cargo»: 6 cargos sin titular y DEMO-007, DEMO-008 «Sin cargo conocido». |
| V4 | Corrección de CL-0011 desde P4: versión 2 vigente y versión 1 histórica; intentar corregir la versión 1 otra vez es rechazado. |
| V5 | P2 filtrado en Compras de bienes · Jefatura: CL-0004 «Confirmado por el cliente» (verde, sólido) junto a CL-0005 «Sugerido por PREVERIX» (punteado, en cursiva, «inferencia, no es un hecho»); los registros DEMO- llevan «Simulado». |
