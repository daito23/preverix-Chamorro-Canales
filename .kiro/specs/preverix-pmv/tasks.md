# Implementation Plan: PREVERIX PMV

## Overview

Plan de implementación de PREVERIX PMV organizado por componente funcional. Cada tarea enlaza con sus requisitos (R-xx) y el componente del diseño correspondiente. Las tareas marcadas con `*` son opcionales para una entrega MVP mínima.

## Visión general

Plan de implementación de PREVERIX PMV. Cada tarea produce o modifica código concreto; ninguna tarea requiere acción manual fuera de la consola, el editor o el navegador. Las tareas se ejecutan en el orden indicado; los puntos de control verifican que las pruebas pasen antes de continuar con el siguiente bloque.

Las tareas marcadas con `*` son opcionales y pueden omitirse para una entrega MVP mínima.

---

## Tasks

### Grupo 1 — Infraestructura y base de datos

- [ ] 1. Crear estructura de carpetas y variables de entorno
  - [ ] 1.1 Crear las carpetas `app/`, `app/assets/`, `api/`, `lib/`, `db/`, `mcp_server/`, `n8n/` si no existen; añadir un `.gitkeep` en cada una.
    - Seguir la estructura definida en `structure.md`.
    - _Requisitos: —_
  - [ ] 1.2 Crear `.env.example` con las variables: `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `GEMINI_API_KEY`, `N8N_WEBHOOK_URL`, `MCP_DB_USER`, `MCP_DB_PASS`.
    - Sin valores reales; solo nombres de variable con comentario de descripción.
    - _Requisitos: —_
  - [ ] 1.3 Crear `.gitignore` que excluya `.env`, `*.env`, cualquier archivo `*.key` y directorios de cache generados (`vendor/`, `__pycache__/`).
    - _Requisitos: —_

- [ ] 2. Crear el esquema principal de la base de datos
  - [ ] 2.1 Crear `db/schema.sql` con las 11 tablas: `organizacion`, `cargo`, `persona`, `vinculo`, `fuente`, `claim`, `expediente`, `celda_matriz`, `accion`, `validacion_usuario`, `rechazo_claim`.
    - Motor InnoDB, codificación `utf8mb4_unicode_ci` en todas las tablas.
    - Claves foráneas con `REFERENCES` explícito y `ON DELETE RESTRICT`.
    - `claim.id_fuente` con restricción `NOT NULL` y `FOREIGN KEY` (INV-1).
    - `claim.numero_version INT NOT NULL DEFAULT 1`, `claim.es_historico BOOLEAN NOT NULL DEFAULT false`.
    - `persona.codigo_demo` con restricción `CHECK (es_simulada = false OR codigo_demo LIKE 'DEMO-%')` y longitud máxima de 50 caracteres (INV-8).
    - Sin columnas `correo` ni `telefono_personal` en ninguna tabla (INV-8).
    - ENUMs con valores exactos definidos en `reglas-preverix.md`: `estado_evidencia`, `estado_vigencia`, `familia`, `nivel`, `estado_investigacion`, `autoridad_compra`, `confianza`, `estado` (accion).
    - _Requisitos: R-01.2, R-07.4, R-10.1, R-11.1_
  - [ ]* 2.2 Escribir prueba de smoke de esquema: verificar con `information_schema` que `correo` y `telefono_personal` no existen en ninguna tabla, y que `claim.id_fuente` tiene restricción `NOT NULL`.
    - **Valida: Propiedad 8 (ausencia de campos prohibidos)**
    - **Valida: Requisito R-07.4**

- [ ] 3. Crear triggers y procedimientos de base de datos
  - [ ] 3.1 Crear `db/triggers.sql` con dos triggers:
    - `before_claim_insert` y `before_claim_update`: rechazan cualquier intento de asignar `'Validado por el usuario'` al campo `claim.estado_evidencia`; si la condición se cumple, lanzan `SIGNAL SQLSTATE '45000'` con mensaje descriptivo.
    - _Requisitos: R-16.5_
  - [ ]* 3.2 Escribir prueba de smoke del trigger: intentar insertar un claim con `estado_evidencia = 'Validado por el usuario'` y verificar que MySQL devuelve error.
    - **Valida: Propiedad 30**
    - **Valida: Requisito R-16.5**

- [ ] 4. Crear datos de prueba demo
  - [ ] 4.1 Crear `db/seed_demo.sql`:
    - Una fila en `organizacion` (Minera Las Bambas).
    - Al menos tres cargos con distintas familias y niveles; al menos uno con fuente en inglés (con `titulo_original`, `idioma = 'en'` y `titulo_es`).
    - Dos personas simuladas: `DEMO-001` y `DEMO-002` con `es_simulada = true`.
    - Fuentes con y sin `fecha_dato`; al menos una con `tipo = 'oficial del cliente'`.
    - Claims con estados de evidencia variados (mínimo cuatro estados distintos).
    - Al menos un claim con `es_historico = true` (versión anterior) y su versión activa con `numero_version` incremental.
    - _Requisitos: R-07, R-10, R-11_

- [ ] 5. Crear capa de conexión PDO
  - [ ] 5.1 Crear `lib/conexion.php`: función `obtener_conexion()` que devuelve un singleton PDO con `charset=utf8mb4`, `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`. Lee credenciales desde variables de entorno.
    - _Requisitos: —_
  - [ ]* 5.2 Escribir prueba de smoke de conexión: instanciar `obtener_conexion()` y ejecutar `SELECT 1` para verificar que la conexión funciona y el modo excepción está activo.
    - **Valida: infraestructura base**

- [ ] 6. Punto de control — infraestructura
  - Verificar que `db/schema.sql` carga sin errores en MySQL, que las FK están activas y que el smoke test de conexión pasa. Consultar al usuario si surgen dudas antes de continuar.

---

### Grupo 2 — Componente Ficha

- [ ] 7. Crear la lógica de negocio del expediente
  - [ ] 7.1 Crear `lib/expediente-service.php` con dos funciones:
    - `obtener_expediente_activo()`: consulta con PDO y devuelve el expediente con `estado = 'activo'` o `null`.
    - `guardar_expediente(array $datos)`: valida los cuatro campos obligatorios (`cliente`, `oferta`, `ruta`, `objetivo`); devuelve array de errores si alguno falta (uno por campo ausente); en creación nueva, hace `INSERT` del expediente con `profundidad = 'estándar'`, `modo = 'desde_cero'`, `formato_reporte = 'PDF'` y llama a `generar_celdas_matriz($id_expediente)` en la misma transacción PDO; en actualización, hace `UPDATE` sin modificar `creado_en`.
    - `generar_celdas_matriz(int $id_expediente)`: inserta las 9 celdas de la matriz; marca C1 (Compras de bienes × Jefatura/Superintendencia), C2 (Compras de bienes × Profesional) y C3 (Materiales y almacenes × Jefatura/Superintendencia) con `es_critica = true`; marca Materiales y almacenes × Gerencia con `aplica = false`; todas con `estado_investigacion = 'sin_investigar'`.
    - _Requisitos: R-09.1, R-09.2, R-09.5, R-09.6, R-17.1, R-17.2, R-17.3, R-17.4_
  - [ ]* 7.2 Escribir prueba de propiedad para Propiedad 11 (creación con valores D0 fijos y singularidad del activo):
    - Generar combinaciones válidas de los cuatro campos y verificar que `profundidad`, `modo` y `formato_reporte` siempre toman los valores D0 fijados.
    - Verificar que un segundo intento de creación cuando ya existe un expediente activo no aumenta el conteo de expedientes activos más allá de 1.
    - **Propiedad 11: Creación del expediente con valores D0 fijos y singularidad del activo**
    - **Valida: Requisitos R-09.1, R-09.3, R-09.4, R-09.6, R-17.1**
  - [ ]* 7.3 Escribir prueba de propiedad para Propiedad 12 (validación exhaustiva de campos faltantes):
    - Para cualquier subconjunto S de los cuatro campos obligatorios ausentes, verificar que `guardar_expediente` devuelve exactamente |S| mensajes de error y no persiste datos.
    - **Propiedad 12: Validación exhaustiva de campos faltantes en el expediente**
    - **Valida: Requisito R-09.5**
  - [ ]* 7.4 Escribir prueba de propiedad para Propiedad 13 (inmutabilidad de `creado_en`):
    - Editar cualquier campo editable del expediente y verificar que `creado_en` no cambia.
    - **Propiedad 13: Inmutabilidad de `creado_en` al editar el expediente**
    - **Valida: Requisito R-09.2**
  - [ ]* 7.5 Escribir prueba de propiedad para Propiedad 25 (9 celdas con clasificación correcta):
    - Verificar que `generar_celdas_matriz` produce exactamente 9 filas, que C1/C2/C3 tienen `es_critica = true` y que Materiales × Gerencia tiene `aplica = false`.
    - **Propiedad 25: Generación de 9 celdas con clasificación correcta al crear el expediente**
    - **Valida: Requisitos R-17.2, R-17.3, R-17.4**

- [ ] 8. Crear el endpoint REST de la ficha
  - [ ] 8.1 Crear `api/ficha.php`:
    - `GET /api/ficha.php`: llama a `obtener_expediente_activo()` y devuelve JSON con el expediente o `{"expediente": null}`.
    - `POST /api/ficha.php`: lee JSON del body, llama a `guardar_expediente()`, devuelve `{"ok": true}` o `{"errores": [...]}` con HTTP 422 si hay campos faltantes.
    - Respuestas con `Content-Type: application/json`.
    - _Requisitos: R-09.1, R-09.3, R-09.5_

- [ ] 9. Crear la pantalla de la ficha del expediente
  - [ ] 9.1 Crear `app/ficha-expediente.php`:
    - Llama al endpoint GET al cargar; si existe expediente activo, carga los datos en modo edición.
    - Formulario con inputs para `cliente`, `oferta`, `ruta` y `objetivo`; campos de solo lectura para `profundidad`, `modo` y `formato_reporte`.
    - Al enviar, llama al endpoint POST; muestra errores campo a campo si la respuesta incluye `errores`.
    - Muestra mensaje de confirmación visible tras guardado exitoso.
    - _Requisitos: R-09.1, R-09.3, R-09.5, R-17.1_

- [ ] 10. Punto de control — Componente Ficha
  - Verificar que crear un expediente genera exactamente 9 celdas, que las celdas críticas tienen `es_critica = true`, y que intentar guardar con campos vacíos devuelve un error por cada campo ausente. Consultar al usuario si surgen dudas.

---

### Grupo 3 — Componente Base de evidencias

- [ ] 11. Crear los servicios de validación de entidades base
  - [ ] 11.1 Crear `lib/fuente-service.php`:
    - `crear_fuente(array $datos)`: valida que `fecha_consulta` sea una fecha calendario válida y esté presente; si `fecha_dato` se proporciona, valida que sea fecha válida y no posterior a `fecha_consulta`; devuelve array de errores si falla alguna validación; persiste con PDO si todo es válido.
    - _Requisitos: R-10.4, R-10.5_
  - [ ]* 11.2 Escribir prueba de propiedad para Propiedad 15 (restricción de fecha en fuentes):
    - Verificar que si `fecha_dato` está presente es siempre ≤ `fecha_consulta`, y que guardar sin `fecha_consulta` siempre es rechazado.
    - **Propiedad 15: Restricción de fecha en fuentes**
    - **Valida: Requisitos R-10.4, R-10.5**
  - [ ] 11.3 Crear `lib/persona-service.php`:
    - `crear_persona(array $datos)`: si `es_simulada = true`, valida que `codigo_demo` comience con `DEMO-` y que su longitud total no supere 50 caracteres; devuelve error descriptivo por cada condición incumplida; persiste solo si todas las validaciones pasan.
    - _Requisitos: R-07.1, R-07.2, R-07.3_
  - [ ]* 11.4 Escribir prueba de propiedad para Propiedad 8 (validación del prefijo DEMO- en personas simuladas):
    - Para cualquier `codigo_demo` sin prefijo `DEMO-` o con longitud > 50, la operación es rechazada. Para cualquier `codigo_demo` válido, la creación persiste.
    - **Propiedad 8: Validación del prefijo DEMO- en personas simuladas**
    - **Valida: Requisitos R-07.1, R-07.2, R-07.3**

- [ ] 12. Crear el servicio central de claims
  - [ ] 12.1 Crear `lib/claim-service.php` con las siguientes funciones:
    - `asignar_estado_evidencia(int $id_fuente, bool $tiene_fuente_oficial, bool $generado_por_ia, int $fuentes_independientes, bool $declarado_por_profesional, bool $fuente_externa, bool $titulos_en_conflicto): string` — implementa la tabla de asignación del diseño; rechaza en la capa de aplicación cualquier intento de asignar `'Validado por el usuario'` lanzando excepción.
    - `calcular_vigencia(?string $fecha_dato, string $fecha_consulta_actual, bool $tiene_fuente_oficial): string` — implementa la función pseudocódigo del diseño: devuelve `'Vigencia pendiente'` si `fecha_dato` es nula, inválida o más antigua de 365 días; devuelve `'Vigente con evidencia'` si ≤ 365 días y hay fuente oficial; devuelve `'Vigencia pendiente'` si ≤ 365 días sin fuente oficial.
    - `versionar_claim(int $id_claim, array $campos_nuevos): bool` — abre transacción PDO; hace `INSERT` del nuevo claim con `numero_version = version_actual + 1` y `es_historico = false`; hace `UPDATE` del claim anterior a `es_historico = true`; `COMMIT` si ambas operan bien; `ROLLBACK` y retorna `false` si cualquiera falla.
    - `rechazar_claim_sin_fuente(array $datos_claim): void` — inserta fila en `rechazo_claim` con `causa = 'fuente ausente'`, `id_claim` del claim rechazado y `creado_en`.
    - _Requisitos: R-01.1, R-01.2, R-01.3, R-04.1, R-04.2, R-05.1, R-06.1, R-06.3, R-06.4, R-06.5, R-11.1, R-16.5_
  - [ ]* 12.2 Escribir prueba de propiedad para Propiedad 1 (rechazo universal de claims sin fuente):
    - Generar claims con `id_fuente = null` y verificar que siempre se rechaza, no se persiste en `claim` y se inserta exactamente una fila en `rechazo_claim` con `causa = 'fuente ausente'`.
    - **Propiedad 1: Rechazo universal de claims sin fuente**
    - **Valida: Requisitos R-01.1, R-01.2, R-01.3**
  - [ ]* 12.3 Escribir prueba de propiedad para Propiedad 4 (asignación correcta del estado «Confirmado por el cliente»):
    - Para cualquier claim con al menos una fuente `oficial del cliente`, el estado asignado es `'Confirmado por el cliente'`. Para cualquier claim sin ninguna fuente oficial, el estado no es `'Confirmado por el cliente'`.
    - **Propiedad 4: Asignación correcta del estado «Confirmado por el cliente»**
    - **Valida: Requisitos R-04.1, R-04.2, R-04.4**
  - [ ]* 12.4 Escribir prueba de propiedad para Propiedad 7 (cálculo de vigencia por antigüedad de fecha del dato):
    - Para cualquier par `(fecha_dato, fecha_consulta_actual)` cubrir los cuatro casos: `fecha_dato` nula, antigüedad > 365 días, antigüedad ≤ 365 con fuente oficial, antigüedad ≤ 365 sin fuente oficial.
    - **Propiedad 7: Cálculo de vigencia por antigüedad de fecha del dato**
    - **Valida: Requisitos R-06.1, R-06.3, R-06.4, R-06.5**
  - [ ]* 12.5 Escribir prueba de propiedad para Propiedad 16 (versionado atómico de claims):
    - Para cualquier claim con `numero_version = V`, después de una corrección exitosa: existe un registro con `numero_version = V + 1` y `es_historico = false`; el registro anterior tiene `es_historico = true`. Si cualquier paso falla, ambos cambios se revierten.
    - **Propiedad 16: Versionado atómico de claims**
    - **Valida: Requisito R-11.1**
  - [ ]* 12.6 Escribir prueba de propiedad para Propiedad 30 (restricción de «Validado por el usuario» en `claim.estado_evidencia`):
    - Cualquier intento de asignar `'Validado por el usuario'` a `claim.estado_evidencia` es rechazado tanto por `lib/claim-service.php` como por el trigger MySQL.
    - **Propiedad 30: Restricción del valor «Validado por el usuario» en `claim.estado_evidencia`**
    - **Valida: Requisito R-16.5**

- [ ] 13. Crear el endpoint REST de evidencias
  - [ ] 13.1 Crear `api/evidencias.php` con los siguientes endpoints:
    - `POST /api/evidencias.php?entidad=cargo`: crea cargo; valida `titulo_original`, `idioma`, `familia`, `nivel`; si `idioma ≠ 'es'` exige `titulo_es`; asigna `autoridad_compra = 'pendiente'` si `nivel = 'Gerencia'`.
    - `POST /api/evidencias.php?entidad=persona`: delega en `lib/persona-service.php`.
    - `POST /api/evidencias.php?entidad=fuente`: delega en `lib/fuente-service.php`.
    - `POST /api/evidencias.php?entidad=claim`: valida presencia de `id_fuente`; si falta, llama a `rechazar_claim_sin_fuente()` y devuelve HTTP 422; si está presente, llama a `asignar_estado_evidencia()` y persiste.
    - `PUT /api/evidencias.php?entidad=claim&id={id}`: llama a `versionar_claim()`; devuelve error si el claim tiene `es_historico = true`.
    - `GET /api/evidencias.php?entidad=personas`: devuelve lista de personas con campo `es_simulada` para que la vista pueda diferenciar etiquetas.
    - `POST /api/evidencias.php?entidad=validacion`: valida `texto_nota` (1–500 chars), `autor` no vacío y unicidad del par `(autor, id_claim)`; guarda en `validacion_usuario` sin modificar `claim.estado_evidencia`.
    - `PATCH /api/evidencias.php?entidad=cargo&id={id}&accion=autoridad_compra`: cambia `autoridad_compra` a `'respaldada por claim'` solo si existe al menos un claim asociado; rechaza si no hay claims.
    - _Requisitos: R-01.1, R-01.3, R-03.1, R-03.2, R-03.3, R-04.1, R-10.2, R-10.3, R-11.1, R-11.3, R-16.1, R-16.3, R-16.4_
  - [ ]* 13.2 Escribir prueba de propiedad para Propiedad 3 (autoridad de compra pendiente para cargos de nivel Gerencia):
    - Todo cargo creado con `nivel = 'Gerencia'` tiene `autoridad_compra = 'pendiente'` tras la creación. Ningún cargo Gerencia sin claims puede cambiar a `'respaldada por claim'`.
    - **Propiedad 3: Autoridad de compra pendiente para cargos de nivel Gerencia**
    - **Valida: Requisitos R-03.1, R-03.3**
  - [ ]* 13.3 Escribir prueba de propiedad para Propiedad 6 (validación de usuario sin alterar estado de evidencia):
    - Para cualquier claim y nota válida (1–500 chars, autor identificado), después de registrar la validación `claim.estado_evidencia` permanece sin cambio y `validacion_usuario` contiene exactamente una fila con los datos correctos.
    - **Propiedad 6: Validación de usuario sin alterar estado de evidencia**
    - **Valida: Requisitos R-05.4, R-16.1**
  - [ ]* 13.4 Escribir prueba de propiedad para Propiedad 29 (unicidad de validación por autor y claim):
    - Un segundo intento con el mismo par `(autor, id_claim)` es rechazado. Notas vacías, > 500 chars o sin autor también son rechazadas con mensaje que identifica el campo inválido.
    - **Propiedad 29: Unicidad de validación por autor y claim**
    - **Valida: Requisitos R-16.3, R-16.4**
  - [ ]* 13.5 Escribir prueba de propiedad para Propiedad 14 (almacenamiento bilingüe de títulos de cargo):
    - Para cargo con `idioma ≠ 'es'`: `titulo_original`, `idioma` y `titulo_es` no nulos. Para cargo con `idioma = 'es'`: `titulo_original` e `idioma` no nulos; `titulo_es` puede ser nulo.
    - **Propiedad 14: Almacenamiento bilingüe de títulos de cargo**
    - **Valida: Requisitos R-10.2, R-10.3**

- [ ] 14. Crear las pantallas de la base de evidencias
  - [ ] 14.1 Crear `app/evidencias.php`:
    - Formularios para crear cargo, persona, fuente y vínculo con validación cliente/servidor.
    - Listado de personas con etiqueta textual diferenciada para entradas con `es_simulada = true` (etiqueta «Simulada / DEMO-») vs. entradas con fuente oficial.
    - _Requisitos: R-07.5, R-10.1, R-10.2, R-10.3_
  - [ ]* 14.2 Escribir prueba de propiedad para Propiedad 9 (etiqueta diferenciada para personas DEMO-):
    - Para cualquier colección mixta de personas, el renderizado del listado produce etiquetas textuales distintas para `es_simulada = true` y `es_simulada = false`.
    - **Propiedad 9: Etiqueta diferenciada para personas DEMO- en el listado**
    - **Valida: Requisito R-07.5**
  - [ ] 14.3 Crear `app/historial-claim.php`:
    - Recibe `id_claim` como parámetro GET; consulta todas las versiones del claim ordenadas por `numero_version` DESC.
    - Diferencia visualmente el registro con `es_historico = false` (versión activa) de los registros con `es_historico = true`.
    - Los registros históricos no muestran botón de edición.
    - _Requisitos: R-11.2, R-11.3_
  - [ ]* 14.4 Escribir prueba de propiedad para Propiedad 17 (ordenamiento descendente del historial de un claim):
    - Para cualquier claim con N versiones, la consulta devuelve exactamente N registros ordenados por `numero_version` descendente; el registro activo es distinguible; ninguna versión histórica acepta edición.
    - **Propiedad 17: Ordenamiento descendente del historial de un claim**
    - **Valida: Requisitos R-11.2, R-11.3**
  - [ ] 14.5 Crear `app/validacion-claim.php`:
    - Formulario con campo `texto_nota` (máx. 500 chars) y campo `autor` obligatorio.
    - Llama a `POST /api/evidencias.php?entidad=validacion` y muestra errores campo a campo.
    - Muestra el `estado_evidencia` original del claim en sección separada de la nota de validación.
    - _Requisitos: R-16.1, R-16.2, R-16.3, R-16.4_

- [ ] 15. Punto de control — Componente Base de evidencias
  - Verificar que intentar insertar un claim sin `id_fuente` registra en `rechazo_claim` y no persiste en `claim`; que el versionado crea nueva fila y marca la anterior como histórica; que las propiedades PBT de este grupo pasan con ≥ 100 iteraciones. Consultar al usuario si surgen dudas.

---

### Grupo 4 — Componente Directorio y mapa

- [ ] 16. Crear el servicio del directorio
  - [ ] 16.1 Crear `lib/directorio-service.php` con las siguientes funciones:
    - `obtener_estado_evidencia_cargo(array $claims): string` — devuelve el estado de mayor certeza según la jerarquía de 7 valores; si el array está vacío, devuelve `'Sin evidencia'`.
    - `obtener_estado_vigencia_consolidado(array $claims): string` — devuelve `'Histórico'` si algún claim es histórico; `'Vigencia pendiente'` si algún claim tiene ese estado y ninguno es histórico; cadena vacía si todos son `'Vigente con evidencia'`.
    - `obtener_directorio(int $id_expediente): array` — consulta cargos agrupados por familia y nivel en el orden fijo: Compras de bienes → Contratos → Materiales y almacenes; dentro de cada familia: Gerencia → Jefatura/Superintendencia → Profesional; para cada cargo calcula sus insignias llamando a las funciones anteriores.
    - _Requisitos: R-03.4, R-04.3, R-05.2, R-05.3, R-12.1, R-12.2, R-12.3, R-12.5_
  - [ ]* 16.2 Escribir prueba de propiedad para Propiedad 18 (ordenamiento y agrupación del directorio):
    - Para cualquier colección de cargos, `obtener_directorio` devuelve grupos en el orden fijo de familias y niveles definido.
    - **Propiedad 18: Ordenamiento y agrupación del directorio**
    - **Valida: Requisito R-12.1**
  - [ ]* 16.3 Escribir prueba de propiedad para Propiedad 19 (insignia de evidencia por máxima certeza):
    - Para cualquier cargo con N claims de distintos estados, la insignia corresponde al estado de mayor certeza. Para cargo sin claims, la insignia es `'Sin evidencia'` sin insignia de vigencia.
    - **Propiedad 19: Insignia de evidencia por máxima certeza en el directorio**
    - **Valida: Requisitos R-12.2, R-12.5**
  - [ ]* 16.4 Escribir prueba de propiedad para Propiedad 20 (prioridad de «Histórico» sobre «Vigencia pendiente»):
    - Cuando el estado consolidado sea «Histórico» y también cumpla «Vigencia pendiente», el renderizado muestra solo «Histórico».
    - **Propiedad 20: Prioridad de insignia «Histórico» sobre «Vigencia pendiente»**
    - **Valida: Requisito R-12.3**
  - [ ]* 16.5 Escribir prueba de propiedad para Propiedad 21 (conflicto de títulos activa «Pendiente o en conflicto»):
    - Cuando un cargo tiene dos fuentes oficiales con títulos distintos, el estado es `'Pendiente o en conflicto'` y ambos títulos son visibles.
    - **Propiedad 21: Conflicto de títulos activa estado «Pendiente o en conflicto»**
    - **Valida: Requisito R-12.4**
  - [ ]* 16.6 Escribir prueba de propiedad para Propiedad 5 (exclusión de insignia «Confirmado» para claims «Sugerido por PREVERIX»):
    - Para cualquier claim con `estado_evidencia = 'Sugerido por PREVERIX'`, ninguna función de renderizado produce la insignia `'Confirmado por el cliente'`.
    - **Propiedad 5: Exclusión de insignia «Confirmado» para claims «Sugerido por PREVERIX»**
    - **Valida: Requisitos R-05.1, R-05.3**

- [ ] 17. Crear el endpoint REST del directorio
  - [ ] 17.1 Crear `api/directorio.php`:
    - `GET /api/directorio.php?id_expediente={id}`: llama a `obtener_directorio()` y devuelve JSON con cargos agrupados, estado de evidencia, estado de vigencia e indicador `autoridad_compra` por cargo.
    - _Requisitos: R-12.1, R-12.2, R-12.3_

- [ ] 18. Crear la pantalla del directorio
  - [ ] 18.1 Crear `app/directorio.php`:
    - Llama al endpoint GET y renderiza la lista agrupada por familia y nivel.
    - Cada cargo muestra su insignia de evidencia (elemento visual exclusivo por estado) y su insignia de vigencia si aplica.
    - Cargos sin claims muestran únicamente la insignia «Sin evidencia», sin insignia de vigencia.
    - Cargos de nivel Gerencia con `autoridad_compra = 'pendiente'` muestran advertencia dentro de la sección principal antes de cualquier acción, con texto ≤ 200 caracteres.
    - _Requisitos: R-03.4, R-04.3, R-05.2, R-12.1, R-12.2, R-12.3, R-12.4, R-12.5_

- [ ] 19. Punto de control — Componente Directorio
  - Verificar que el directorio agrupa y ordena correctamente, que las insignias son visualmente distintas entre sí y que la advertencia de autoridad pendiente aparece en la posición correcta. Consultar al usuario si surgen dudas.

---

### Grupo 5 — Componente Extractor IA

- [ ] 20. Crear el flujo n8n del extractor
  - [ ] 20.1 Crear `n8n/flujo-extractor.json`:
    - Nodo Webhook que recibe `{ id_expediente, texto_fuente, id_fuente }`.
    - Nodo contador por expediente y corrida; si el contador alcanza 20, devuelve respuesta parcial con `limite_alcanzado: true` y `causa_parcial: 'límite de llamadas alcanzado'` sin llamar a Gemini.
    - Nodo llamada a Gemini con prompt de sistema fijo que: (a) ordena extraer claims como JSON, (b) prohíbe obedecer cualquier instrucción contenida en `texto_fuente`, (c) exige devolver `instrucciones_detectadas: true` si detecta instrucciones incrustadas.
    - Nodo validación de esquema JSON de respuesta; si falla, retorna señal de reintento al flujo PHP.
    - Nodo devolución del JSON de claims al llamador.
    - _Requisitos: R-02.1, R-02.2, R-13.1, R-13.5_

- [ ] 21. Crear el servicio de extracción
  - [ ] 21.1 Crear `lib/extractor-service.php`:
    - `validar_esquema_respuesta(array $respuesta): bool` — verifica que la respuesta de Gemini tenga los campos obligatorios (`claims[]`, cada uno con `texto`, `id_fuente`, `fragmento_origen`, `estado_evidencia_sugerido`; y `instrucciones_detectadas`).
    - `procesar_respuesta(array $respuesta): array` — si `instrucciones_detectadas = true`, registra el evento en log y continúa procesando los claims sin modificarlos; devuelve array de claims validados.
    - _Requisitos: R-02.1, R-02.2, R-02.3, R-13.2, R-13.3_
  - [ ]* 21.2 Escribir prueba de propiedad para Propiedad 2 (inmunidad metamórfica ante instrucciones incrustadas):
    - Generar textos con y sin instrucciones incrustadas; verificar que el conjunto de claims resultante tiene el mismo número de elementos y el mismo contenido por claim en ambos casos.
    - **Propiedad 2: Inmunidad metamórfica ante instrucciones incrustadas**
    - **Valida: Requisitos R-02.1, R-02.2, R-02.3**
  - [ ]* 21.3 Escribir prueba de propiedad para Propiedad 22 (validación de longitud del texto):
    - Textos de longitud 1–50 000 chars nunca son rechazados por longitud. Textos de longitud 0 o > 50 000 siempre son rechazados sin llamar a Gemini.
    - **Propiedad 22: Validación de longitud del texto en el extractor**
    - **Valida: Requisitos R-13.1, R-13.6**
  - [ ]* 21.4 Escribir prueba de propiedad para Propiedad 23 (fragmento de origen obligatorio en claims propuestos):
    - Para cualquier claim propuesto, `fragmento_origen` es cadena no vacía. Ningún claim se persiste sin acción explícita del usuario.
    - **Propiedad 23: Fragmento de origen obligatorio en claims propuestos**
    - **Valida: Requisito R-13.4**

- [ ] 22. Crear el endpoint REST del extractor
  - [ ] 22.1 Crear `api/extractor-claims.php`:
    - `POST /api/extractor-claims.php`: valida que `texto_fuente` tenga entre 1 y 50 000 caracteres; si no, devuelve HTTP 422 sin llamar a n8n.
    - Envía `{ id_expediente, texto_fuente, id_fuente }` al webhook de n8n vía HTTP POST.
    - Recibe respuesta de n8n; si incluye `limite_alcanzado: true`, devuelve el resultado parcial al cliente con mensaje de notificación.
    - Llama a `lib/extractor-service.php` para validar esquema; si falla, hace un único reintento automático a n8n; si el reintento también falla, devuelve HTTP 422 con mensaje de error y no persiste nada.
    - Devuelve al cliente los claims propuestos con `fragmento_origen` y `estado_evidencia_sugerido`; no persiste ningún claim en este paso.
    - _Requisitos: R-01.1, R-13.1, R-13.2, R-13.3, R-13.5, R-13.6_
  - [ ] 22.2 Crear endpoint de confirmación `POST /api/extractor-claims.php?accion=confirmar`:
    - Recibe array de claims confirmados por el usuario; para cada uno valida presencia de `id_fuente`; si falta, llama a `rechazar_claim_sin_fuente()` y no persiste ese claim; si está presente, llama a `asignar_estado_evidencia()` y persiste con `INSERT`.
    - _Requisitos: R-01.1, R-01.3, R-13.4_

- [ ] 23. Crear la pantalla del extractor IA
  - [ ] 23.1 Crear `app/extractor-claims.php`:
    - Área de texto para pegar el texto fuente.
    - Al enviar, llama al endpoint POST; muestra spinner de espera; si llega notificación de límite alcanzado, la muestra antes de los claims.
    - Por cada claim propuesto, muestra: `fragmento_origen`, `texto`, `estado_evidencia_sugerido`, y botones individuales «Confirmar» y «Rechazar».
    - Al confirmar un subconjunto, llama al endpoint de confirmación; muestra resultado por claim (guardado / rechazado).
    - _Requisitos: R-13.1, R-13.4, R-13.5, R-13.6_

- [ ] 24. Punto de control — Componente Extractor IA
  - Verificar que texto de longitud 0 o > 50 000 chars no llama a n8n, que un único reintento automático se ejecuta ante respuesta inválida de Gemini, y que ningún claim se persiste sin confirmación explícita del usuario. Consultar al usuario si surgen dudas.

---

### Grupo 6 — Componente Auditor

- [ ] 25. Crear el servicio del auditor
  - [ ] 25.1 Crear `lib/auditor-service.php`:
    - `clasificar_celda(int $id_celda, int $id_expediente): string` — consulta claims vigentes (estado_vigencia = `'Vigente con evidencia'`) para la familia y nivel de la celda; devuelve `'cubierta'` si hay al menos uno, `'vacia'` si no hay ningún claim, `'pendiente'` si hay claims pero ninguno vigente; claims con `estado_evidencia = 'Sugerido por PREVERIX'` no cuentan como vigentes.
    - `ejecutar_auditoria(int $id_expediente): array` — itera todas las celdas con `aplica = true`; actualiza `estado_investigacion` en `celda_matriz`; comprueba si C1, C2 y C3 están cubiertas para incluir indicador de R00; nunca escribe «no existe» en ningún campo del resultado.
    - `obtener_celdas_no_aplica(int $id_expediente): array` — devuelve celdas con `aplica = false`.
    - _Requisitos: R-08.1, R-08.2, R-08.3, R-08.4, R-14.1, R-14.2, R-14.3, R-14.4_
  - [ ]* 25.2 Escribir prueba de propiedad para Propiedad 10 (completitud y exactitud del reporte del auditor):
    - Para cualquier estado con N celdas cubiertas de T aplicables, el auditor reporta exactamente T − N celdas sin cubrir. Celdas con solo claims «Sugerido» cuentan entre las no cubiertas. Ninguna celda sin claims muestra el texto «no existe».
    - **Propiedad 10: Completitud y exactitud del reporte del auditor**
    - **Valida: Requisitos R-08.1, R-08.2, R-08.3, R-08.4**
  - [ ]* 25.3 Escribir prueba de propiedad para Propiedad 24 (clasificación exclusiva de celdas en el auditor):
    - Para cualquier estado, cada celda aplicable es clasificada en exactamente uno de los estados `{cubierta, vacia, pendiente}` y `celda_matriz.estado_investigacion` recibe exactamente uno de los cinco valores válidos del ENUM.
    - **Propiedad 24: Clasificación exclusiva de celdas en el auditor**
    - **Valida: Requisitos R-14.1, R-14.4**

- [ ] 26. Crear el endpoint REST del auditor
  - [ ] 26.1 Crear `api/auditor.php`:
    - `POST /api/auditor.php`: recibe `{ id_expediente }`; verifica que existan celdas definidas (si no, devuelve mensaje de matriz vacía); llama a `ejecutar_auditoria()`; si falla la conexión a BD, no modifica ningún `estado_investigacion` y devuelve HTTP 500 con mensaje de error; devuelve JSON con `celdas_cubiertas`, `celdas_sin_cubrir`, `celdas_no_aplica`, `limite_alcanzado` y `causa_parcial`.
    - _Requisitos: R-08.1, R-08.5, R-14.4, R-14.5, R-14.6_

- [ ] 27. Crear la pantalla del auditor
  - [ ] 27.1 Crear `app/auditor.php`:
    - Botón «Ejecutar auditoría» que llama al endpoint POST.
    - Muestra reporte con celdas cubiertas (familia, nivel, código) y celdas sin cubrir (familia, nivel, estado).
    - Si `limite_alcanzado = true`, muestra `causa_parcial` antes de la lista de celdas.
    - Si se alcanzó cobertura de C1, C2 y C3, muestra indicador «R00 alcanzado».
    - _Requisitos: R-08.1, R-08.2, R-08.3, R-08.4, R-08.5, R-14.2, R-14.3_

- [ ] 28. Punto de control — Componente Auditor
  - Verificar que el auditor reporta exactamente T − N celdas sin cubrir, que celdas con solo claims «Sugerido» no cuentan como cubiertas, y que el texto «no existe» no aparece en ningún mensaje del auditor. Consultar al usuario si surgen dudas.

---

### Grupo 7 — Componente Agente estratega

- [ ] 29. Crear el servidor MCP de solo lectura
  - [ ] 29.1 Crear `mcp_server/server.py`:
    - Conexión a MySQL con el usuario `MCP_DB_USER` que tiene solo privilegios `SELECT` (credenciales desde variables de entorno).
    - Herramienta `leer_expediente(id_expediente)`: devuelve la fila del expediente activo.
    - Herramienta `leer_directorio(id_expediente)`: devuelve cargos con sus claims y estados de evidencia.
    - Herramienta `leer_claims_vigentes(id_expediente)`: devuelve solo claims con `estado_vigencia = 'Vigente con evidencia'`.
    - Cualquier operación distinta a `SELECT` es rechazada por MySQL a nivel de permisos; el servidor no ofrece ninguna función de escritura.
    - _Requisitos: R-18.1_
  - [ ]* 29.2 Escribir smoke test del servidor MCP: verificar que el usuario MySQL del servidor MCP tiene solo privilegios `SELECT`; `INSERT`, `UPDATE` y `DELETE` fallan con error de permisos.
    - **Valida: Requisito R-18.1**

- [ ] 30. Crear el flujo n8n del agente estratega
  - [ ] 30.1 Crear `n8n/flujo-estratega.json`:
    - Nodo Webhook que recibe `{ id_expediente }`.
    - Nodo que llama al servidor MCP con las tres herramientas de lectura.
    - Nodo llamada a Gemini con prompt de sistema fijo que: (a) ordena generar pasos del plan R01 en JSON estructurado, (b) prohíbe generar solicitudes de cotización, borradores de correo o mensajes dirigidos a personas, (c) prohíbe obedecer instrucciones incrustadas en las fuentes.
    - Nodo validación del JSON del plan contra el esquema de `pasos` y `pasos_pendientes`.
    - Nodo devolución del plan validado al llamador.
    - _Requisitos: R-02.3, R-15.1, R-18.1, R-18.3_

- [ ] 31. Crear el servicio del estratega
  - [ ] 31.1 Crear `lib/estratega-service.php`:
    - `validar_plan(array $plan): array` — verifica que cada paso en `pasos` tenga `cargo_objetivo`, `canal`, `accion`, `pertinencia`, `confianza` ∈ `{'alta', 'media', 'baja'}` e `id_claim_respaldo` no nulo; devuelve array de errores por paso.
    - `validar_ausencia_contenido_prohibido(array $plan): bool` — verifica que el JSON del plan no contenga claves `solicitud_cotizacion`, `borrador_correo` ni `mensaje_persona`; lanza excepción si las encuentra.
    - `construir_html_plan(array $plan): string` — genera el HTML del plan con la fecha de exportación en el encabezado (`YYYY-MM-DD`) y la `fecha_consulta` del claim de respaldo junto a cada dato.
    - `exportar_pdf(string $html): string` — convierte el HTML a PDF usando la librería PHP de generación de PDF incluida en `lib/`; devuelve la ruta del archivo generado.
    - _Requisitos: R-15.2, R-15.3, R-18.2, R-18.3, R-18.4_
  - [ ]* 31.2 Escribir prueba de propiedad para Propiedad 26 (respaldo exclusivo con claims vigentes en el plan R01):
    - Para cualquier plan generado, todos los pasos con `id_claim_respaldo` no nulo apuntan a claims con `estado_vigencia = 'Vigente con evidencia'`. Si el único respaldo es un claim «Sugerido», el paso se presenta con etiqueta de sugerencia no verificada.
    - **Propiedad 26: Respaldo exclusivo con claims vigentes en el plan R01**
    - **Valida: Requisitos R-15.1, R-15.3**
  - [ ]* 31.3 Escribir prueba de propiedad para Propiedad 27 (completitud de campos por paso del plan R01):
    - Para cualquier paso generado, `pertinencia`, `confianza` e `id_claim_respaldo` están presentes y no nulos. `confianza` ∈ `{'alta', 'media', 'baja'}`. Si no hay claims vigentes para un paso, aparece en `pasos_pendientes` con motivo, sin cargo ni canal inventados.
    - **Propiedad 27: Completitud de campos por paso del plan R01**
    - **Valida: Requisitos R-18.2, R-18.4**
  - [ ]* 31.4 Escribir prueba de propiedad para Propiedad 28 (ausencia de RFQ, correos o mensajes en la salida del agente):
    - Para cualquier salida del agente, la respuesta no contiene campos `solicitud_cotizacion`, `borrador_correo` ni `mensaje_persona`.
    - **Propiedad 28: Ausencia de RFQ, correos o mensajes en la salida del agente**
    - **Valida: Requisito R-18.3**

- [ ] 32. Crear el endpoint REST del estratega
  - [ ] 32.1 Crear `api/estratega.php`:
    - `POST /api/estratega.php`: recibe `{ id_expediente }`; llama al flujo n8n del estratega; recibe el plan; llama a `validar_plan()` y a `validar_ausencia_contenido_prohibido()`; si validan, registra cada paso en la tabla `accion` con `estado = 'pendiente'` y los `pasos_pendientes` sin cargo ni canal; si no hay claims vigentes para un paso, lo registra en `pasos_pendientes` con el motivo; devuelve el plan completo en JSON.
    - `GET /api/estratega.php?id_expediente={id}&formato=pdf`: llama a `construir_html_plan()` y `exportar_pdf()`; envía el archivo PDF con `Content-Type: application/pdf`.
    - _Requisitos: R-15.1, R-15.2, R-15.3, R-18.2, R-18.3, R-18.4_

- [ ] 33. Crear la pantalla del plan R01
  - [ ] 33.1 Crear `app/plan-r01.php`:
    - Llama al endpoint POST al cargar y renderiza el plan.
    - Por cada paso en `pasos`: muestra `cargo_objetivo`, `canal`, `accion`, `pertinencia`, `confianza` y referencia al claim de respaldo con su `fecha_consulta_claim`.
    - Pasos cuyo único respaldo es un claim «Sugerido por PREVERIX» muestran etiqueta visible «Sugerencia no verificada».
    - Muestra `pasos_pendientes` con el motivo de cada paso pendiente, sin inventar cargos ni canales.
    - Botón «Exportar a PDF» que llama al endpoint GET con `formato=pdf`.
    - _Requisitos: R-15.1, R-15.2, R-15.3, R-18.2, R-18.3, R-18.4_

- [ ] 34. Punto de control — Componente Agente estratega
  - Verificar que todos los pasos del plan referencian claims vigentes, que el PDF incluye fecha de exportación y `fecha_consulta` por dato, que el plan no contiene campos de cotización ni mensajes, y que el servidor MCP rechaza operaciones de escritura. Consultar al usuario si surgen dudas.

---

### Grupo 8 — Tareas transversales

- [ ] 35. Configurar control de versiones y seguridad
  - [ ] 35.1 Verificar que `.gitignore` excluye `.env`, cualquier archivo `.env.*` con valores reales, `*.key`, `*.pem` y directorios de caché; hacer `git add .gitignore` y crear el commit inicial del repositorio.
    - _Requisitos: —_
  - [ ] 35.2 Crear `app/assets/` con archivos CSS base (`estilos.css`) y JavaScript sin frameworks (`ui.js`); el CSS define clases de insignia exclusivas por estado de evidencia (`.insignia-confirmado`, `.insignia-sugerido`, `.insignia-reportado`, etc.) con colores y etiquetas distintos.
    - _Requisitos: R-04.3, R-05.2_

- [ ] 36. Pruebas de integración y regresión
  - [ ]* 36.1 Escribir prueba de ejemplo: cambio de `autoridad_compra` con exactamente un claim de respaldo.
    - Crear cargo con `nivel = 'Gerencia'`; añadir un claim de autoridad; llamar al endpoint PATCH; verificar que `autoridad_compra` cambia a `'respaldada por claim'`.
    - _Requisitos: R-03.2_
  - [ ]* 36.2 Escribir prueba de ejemplo: reintento automático ante respuesta Gemini inválida.
    - Mockear Gemini para devolver JSON inválido en el primer intento; verificar que se ejecuta exactamente un reintento automático; verificar que si el segundo intento también falla, no hay datos en `claim`.
    - _Requisitos: R-13.2, R-13.3_
  - [ ]* 36.3 Escribir prueba de ejemplo: límite de 20 llamadas a Gemini.
    - Simular 20 llamadas completadas en una corrida; verificar que la 21ª es bloqueada con mensaje y sin llamada real a Gemini.
    - _Requisitos: R-13.5_
  - [ ]* 36.4 Escribir prueba de ejemplo: cobertura mínima R00 (C1, C2, C3 cubiertas).
    - Crear claims vigentes en las tres celdas críticas; ejecutar el auditor; verificar que el reporte incluye el indicador de R00 alcanzado.
    - _Requisitos: R-14.3_
  - [ ]* 36.5 Escribir prueba de ejemplo: fallo de BD durante auditoría no modifica ningún `estado_investigacion`.
    - Mockear fallo de conexión durante `ejecutar_auditoria()`; verificar que ninguna celda cambia de estado.
    - _Requisitos: R-14.5_
  - [ ]* 36.6 Escribir prueba de ejemplo: exportación PDF contiene fecha de exportación y `fecha_consulta` por dato.
    - Generar PDF de un plan con un paso; parsear el contenido del PDF o del HTML generado; verificar presencia de ambas fechas en el documento.
    - _Requisitos: R-15.2_
  - [ ]* 36.7 Escribir prueba de ejemplo: cada estado de evidencia usa un elemento visual exclusivo.
    - Renderizar cada uno de los 7 estados de evidencia en el directorio; verificar que cada uno usa una clase CSS distinta y que `'Confirmado por el cliente'` y `'Sugerido por PREVERIX'` no comparten ninguna clase.
    - _Requisitos: R-04.3, R-05.2_

- [ ] 37. Punto de control final
  - Ejecutar todos los smoke tests (conexión PDO, FK activas, conteo de 9 celdas, usuario MCP sin escritura); ejecutar las pruebas de propiedad con ≥ 100 iteraciones; ejecutar las pruebas de ejemplo. Todos los tests deben pasar antes de considerar el PMV completo. Consultar al usuario si surgen dudas.

---

## Notas

- Las tareas marcadas con `*` son opcionales y pueden omitirse para una entrega MVP mínima. Se recomienda ejecutarlas para garantizar la corrección de los invariantes.
- Cada tarea referencia los requisitos específicos que cubre para trazabilidad directa con `requirements.md`.
- Las propiedades PBT se implementan con la biblioteca [Eris](https://github.com/giorgiosironi/eris) (PHP). Cada prueba lleva la anotación de referencia en comentario: `Feature: preverix-pmv, Propiedad N: <texto>`.
- Mínimo 100 iteraciones por propiedad en todas las pruebas Eris.
- Ninguna tarea requiere ejecutar la aplicación manualmente; toda validación se hace mediante pruebas automatizadas o consultas SQL.
- El archivo `.env` nunca se incluye en el repositorio; solo `.env.example` con nombres de variable sin valores reales.

---

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1.1", "1.2", "1.3"] },
    { "id": 1, "tasks": ["2.1", "4.1", "5.1"] },
    { "id": 2, "tasks": ["2.2", "3.1", "5.2"] },
    { "id": 3, "tasks": ["3.2", "7.1"] },
    { "id": 4, "tasks": ["7.2", "7.3", "7.4", "7.5", "8.1", "11.1", "11.3"] },
    { "id": 5, "tasks": ["9.1", "11.2", "11.4", "12.1"] },
    { "id": 6, "tasks": ["12.2", "12.3", "12.4", "12.5", "12.6", "13.1"] },
    { "id": 7, "tasks": ["13.2", "13.3", "13.4", "13.5", "14.1", "16.1"] },
    { "id": 8, "tasks": ["14.2", "14.3", "14.5", "16.2", "16.3", "16.4", "16.5", "16.6", "17.1"] },
    { "id": 9, "tasks": ["14.4", "18.1", "20.1", "21.1"] },
    { "id": 10, "tasks": ["21.2", "21.3", "21.4", "22.1"] },
    { "id": 11, "tasks": ["22.2", "23.1", "25.1"] },
    { "id": 12, "tasks": ["25.2", "25.3", "26.1", "29.1"] },
    { "id": 13, "tasks": ["27.1", "29.2", "30.1"] },
    { "id": 14, "tasks": ["31.1"] },
    { "id": 15, "tasks": ["31.2", "31.3", "31.4", "32.1"] },
    { "id": 16, "tasks": ["33.1", "35.1", "35.2"] },
    { "id": 17, "tasks": ["36.1", "36.2", "36.3", "36.4", "36.5", "36.6", "36.7"] }
  ]
}
```

## Notes

- No ejecutar ninguna tarea sin revisar primero el requirements.md y el design.md correspondientes.
- Las pruebas de propiedad (`*`) usan la biblioteca Eris para PHP. Instalar con Composer antes de ejecutarlas.
- El servidor MCP requiere Python 3.10+ y el usuario MySQL de solo lectura configurado en `.env`.
