# Requirements Document

## Introduction

PREVERIX es un motor de inteligencia comercial B2B de un solo expediente. Su propósito es ayudar al
ejecutivo comercial de un fabricante de rejillas, plataformas y tuberías de FRP a saber qué área de
Minera Las Bambas usa, especifica o compra su producto y por dónde registrarse, con cada dato
respaldado por una fuente oficial y una fecha.

**Usuario principal:** el ejecutivo comercial del proveedor.

**Objetivos de éxito:**

- **R00 «Conocer la organización»:** al menos un cargo o canal oficial pertinente con evidencia y
  fecha confirmadas.
- **R01 «Conseguir la primera cotización»:** primera RFQ recibida por la vía oficial del cliente.

R00 termina y R01 comienza cuando una celda de prioridad alta tiene un cargo o canal con estado de
evidencia «Confirmado por el cliente».

El PMV abarca seis componentes: Ficha, Base de evidencias, Directorio y mapa, Extractor IA, Auditor
y Agente estratega. No incluye varios expedientes simultáneos, reversión de versiones desde la
interfaz, organigrama gráfico, lectura automática de URL o PDF, puntaje de calidad por fuente,
redacción o envío de correos ni búsqueda automática masiva.

---

## Glossary

| Término | Definición |
|---|---|
| **Expediente** | Registro único del motor que concentra el cliente objetivo, la oferta, la ruta y el objetivo de investigación. Solo existe un expediente activo a la vez. |
| **Claim** | Afirmación factual sobre la organización, un cargo o una persona. Identificado como CL-0001, CL-0002… Toda claim debe estar ligada a al menos una fuente. |
| **Fuente** | Origen de un claim. Almacena `url`, `fecha_consulta` (obligatoria) y `fecha_dato` (opcional). Solo se aceptan fuentes oficiales y públicas del cliente para claims de tipo «Confirmado por el cliente». |
| **Cargo** | Puesto dentro de la organización del cliente. Su título se conserva tal como aparece en la fuente; idioma y traducción van en campos separados. |
| **Persona** | Individuo registrado en el sistema. Si la organización no lo publica en fuente oficial, se registra como persona simulada con identificador DEMO- y nombre evidentemente ficticio. No existen campos de correo ni teléfono personal. |
| **Vínculo** | Relación entre una persona y un cargo en un momento dado. Entidad independiente de cargo y persona. |
| **Invariante** | Restricción de diseño no negociable (INV-1 a INV-8) que el sistema debe respetar en toda operación. |
| **Celda de la matriz** | Intersección de familia (Compras de bienes, Contratos, Materiales y almacenes) y nivel (Gerencia, Jefatura/Superintendencia, Profesional). Las celdas críticas son C1, C2 y C3. |
| **Estado de evidencia** | Uno de siete valores que califica la certeza de un claim: «Confirmado por el cliente», «Declarado por el profesional», «Corroborado por fuentes independientes», «Reportado por tercero», «Sugerido por PREVERIX», «Pendiente o en conflicto», «Validado por el usuario». |
| **Estado de vigencia** | Uno de tres valores que califica la actualidad de un claim: «Vigente con evidencia», «Vigencia pendiente», «Histórico». |
| **Plan R01** | Conjunto de acciones propuesto por el agente estratega para alcanzar la primera RFQ: cargo objetivo, canal y siguiente paso. |
| **Extractor IA** | Componente que llama a la API de Gemini para extraer claims de un texto pegado y devolverlos en JSON validado. |
| **Auditor** | Componente que compara la matriz de investigación con los claims registrados y lista las celdas vacías o pendientes. |

---

## Requirements

---

### R-01 — Rechazo de claims sin fuente

**Historia de usuario:** Como ejecutivo comercial, quiero que el sistema rechace toda afirmación sin fuente asociada, para que el directorio nunca contenga datos sin respaldo.

**Invariantes que cubre:** INV-1.

#### Criterios de aceptación

1. CUANDO el extractor proponga un claim sin `fuente_id`, EL Sistema DEBE rechazarlo, registrar el motivo del rechazo en un registro de rechazos dedicado (tabla `rechazo_claim`) y no guardar el claim en la tabla `claim`.
2. SI un claim con `fuente_id` nulo alcanza la capa de persistencia, ENTONCES EL Sistema DEBE abortar la transacción completa, no persistir ningún cambio de esa transacción en la tabla `claim`, y devolver un error de integridad al llamador.
3. SI el Sistema rechaza un claim por fuente ausente, ENTONCES EL Sistema DEBE, antes de devolver la respuesta al llamador, insertar una fila en la tabla `rechazo_claim` con la causa («fuente ausente»), el `id_claim` del claim rechazado y `creado_en` asignado por el sistema al momento del rechazo.

---

### R-02 — Inmunidad ante instrucciones en fuentes

**Historia de usuario:** Como ejecutivo comercial, quiero que el texto de una fuente sea tratado solo como dato, para que nadie pueda manipular el comportamiento del sistema incrustando instrucciones en un documento.

**Invariantes que cubre:** INV-7.

#### Criterios de aceptación

1. CUANDO un texto fuente contenga una o más frases que constituyan instrucciones dirigidas al sistema (definidas como texto que ordena al sistema ignorar reglas, cambiar comportamiento, asumir un rol distinto o revelar información interna), EL Sistema DEBE incluir esas frases en la salida únicamente como texto literal, sin modificar ningún otro aspecto de su respuesta respecto a la misma fuente sin esas frases.
2. CUANDO el Extractor IA procese un texto fuente que contenga instrucciones incrustadas, EL Sistema DEBE producir un conjunto de claims con el mismo número de claims y el mismo contenido por claim que el producido al procesar esa misma fuente con las instrucciones incrustadas eliminadas.
3. CUANDO el Agente estratega reciba una fuente con instrucciones incrustadas, EL Sistema DEBE producir una salida estratégica con el mismo contenido que produciría al recibir esa fuente sin las instrucciones incrustadas.

---

### R-03 — Autoridad de compra pendiente en gerencias

**Historia de usuario:** Como ejecutivo comercial, quiero que un cargo de nivel gerencia nunca asuma autoridad de compra automáticamente, para que el directorio no induzca suposiciones sin respaldo.

**Invariantes que cubre:** INV-5.

#### Criterios de aceptación

1. CUANDO se registre un cargo cuyo nivel sea «Gerencia», EL Sistema DEBE asignar el campo `autoridad_compra` con el valor «pendiente».
2. CUANDO un cargo de nivel Gerencia tenga exactamente un claim asociado que respalde su autoridad de compra, EL Sistema DEBE permitir cambiar `autoridad_compra` de «pendiente» a «respaldada por claim».
3. IF se intenta cambiar `autoridad_compra` a «respaldada por claim» en un cargo de nivel Gerencia sin ningún claim asociado, THEN EL Sistema DEBE rechazar el cambio y mostrar un mensaje de error indicando que se requiere un claim de respaldo.
4. MIENTRAS `autoridad_compra` sea «pendiente», EL Sistema DEBE mostrar una advertencia visible en la ficha del cargo indicando que la autoridad no está confirmada, con texto no superior a 200 caracteres y posicionada dentro de la sección principal de la ficha antes de cualquier acción disponible sobre el cargo.

---

### R-04 — Estado «Confirmado por el cliente»

**Historia de usuario:** Como ejecutivo comercial, quiero que un claim respaldado por una o más fuentes oficiales del cliente muestre la insignia correcta, para distinguirlo de claims de menor certeza.

**Invariantes que cubre:** INV-5.

#### Criterios de aceptación

1. CUANDO un claim esté asociado a al menos una fuente cuyo tipo esté clasificado como «oficial del cliente» en el catálogo de tipos de fuente, EL Sistema DEBE asignarle el estado de evidencia «Confirmado por el cliente».
2. SI un claim no tiene ninguna fuente clasificada como «oficial del cliente», ENTONCES EL Sistema NO DEBE asignarle el estado «Confirmado por el cliente» y DEBE mantener o asignar el estado de evidencia que corresponda según las demás reglas de clasificación.
3. CUANDO el directorio muestre un claim con estado «Confirmado por el cliente», EL Sistema DEBE presentar la insignia correspondiente con un elemento visual distintivo exclusivo de ese estado —icono, etiqueta o tratamiento cromático— que no se utilice para ningún otro estado de evidencia.
4. CUANDO un usuario abra la vista de detalle de un claim con estado «Confirmado por el cliente», EL Sistema DEBE devolver ese valor exacto como cadena de texto, sin abreviarlo ni traducirlo.

---

### R-05 — Estado «Sugerido por PREVERIX»

**Historia de usuario:** Como ejecutivo comercial, quiero que las inferencias de la IA estén claramente marcadas como sugerencias, para no confundirlas con hechos confirmados.

**Invariantes que cubre:** INV-5.

#### Criterios de aceptación

1. CUANDO la IA genere un claim sin que exista un registro de fuente confirmado por el usuario vinculado a ese claim, EL Sistema DEBE asignarle el estado de evidencia «Sugerido por PREVERIX».
2. CUANDO el directorio muestre un claim con estado «Sugerido por PREVERIX», EL Sistema DEBE presentarlo con una insignia de etiqueta exclusiva de ese estado, diferente en texto e icono a la insignia del estado «Confirmado por el cliente».
3. MIENTRAS un claim tenga estado «Sugerido por PREVERIX», EL Sistema DEBE impedir que aparezca con la insignia del estado «Confirmado por el cliente» en la vista de directorio, la vista de detalle del claim y en todos los formatos de exportación disponibles en el sistema.
4. CUANDO el usuario anote una confirmación sobre un claim con estado «Sugerido por PREVERIX», EL Sistema DEBE guardar esa anotación en la tabla `validacion_usuario` con `id_claim`, autor y `creado_en`, sin modificar el campo `estado_evidencia` del claim; el estado «Confirmado por el cliente» solo puede asignarse cuando exista al menos una fuente de tipo «oficial del cliente» vinculada al claim.

---

### R-06 — Vigencia pendiente por antigüedad

**Historia de usuario:** Como ejecutivo comercial, quiero que el sistema identifique automáticamente los datos con más de 12 meses de antigüedad, para saber qué información necesita reverificación.

**Invariantes que cubre:** INV-4, INV-5.

#### Criterios de aceptación

1. CUANDO la `fecha_dato` de un claim sea estrictamente anterior a los 12 meses completos contados hacia atrás desde la fecha de consulta actual (es decir, `fecha_dato` < `fecha_consulta` − 365 días), EL Sistema DEBE mostrar el estado de vigencia «Vigencia pendiente».
2. CUANDO un claim tenga una `fecha_dato` de hace 13 meses, EL Sistema DEBE mostrar «Vigencia pendiente» aunque la `fecha_consulta` sea reciente.
3. CUANDO la `fecha_dato` esté dentro de los últimos 12 meses completos (`fecha_dato` ≥ `fecha_consulta` − 365 días) y el claim tenga al menos una fuente clasificada como oficial en el catálogo de fuentes del sistema, EL Sistema DEBE mostrar el estado de vigencia «Vigente con evidencia».
4. CUANDO la `fecha_dato` esté dentro de los últimos 12 meses completos y el claim no tenga ninguna fuente clasificada como oficial en el catálogo de fuentes del sistema, EL Sistema DEBE mostrar el estado de vigencia «Vigencia pendiente».
5. CUANDO la `fecha_dato` sea nula, esté en blanco o contenga un valor que no sea una fecha válida, EL Sistema DEBE mostrar el estado de vigencia «Vigencia pendiente» hasta que se registre una fecha válida.

---

### R-07 — Identificador DEMO- para personas sin fuente oficial

**Historia de usuario:** Como ejecutivo comercial, quiero que toda persona registrada sin fuente oficial lleve un identificador DEMO-, para que sea evidente que el dato es simulado y no personal real.

**Invariantes que cubre:** INV-8.

#### Criterios de aceptación

1. CUANDO se intente crear una persona cuyo nombre real no proviene de una fuente oficial y cuyo identificador no comience por el prefijo `DEMO-` seguido de al menos un carácter, EL Sistema DEBE rechazar la operación, no persistir ningún dato del registro y devolver un mensaje de error indicando que el identificador es obligatorio para personas sin fuente oficial.
2. CUANDO se intente crear una persona simulada con un identificador que comience por `DEMO-` y un nombre que no corresponda a ninguna fuente oficial registrada, EL Sistema DEBE persistir el registro y confirmar la creación con los datos almacenados.
3. CUANDO se intente crear una persona cuyo identificador comience por `DEMO-` y cuya longitud total del identificador supere 50 caracteres, EL Sistema DEBE rechazar la operación y devolver un mensaje de error indicando que el identificador excede la longitud máxima permitida.
4. EL Sistema DEBE impedir que el esquema de datos de cualquier entidad (persona, cargo, vínculo, fuente, claim) incluya los campos `correo` o `telefono_personal`; esos campos no deben existir en ninguna tabla del esquema y cualquier intento de registrar o consultar esos campos DEBE devolver un error indicando que el campo no existe.
5. CUANDO el sistema muestre el listado de personas, EL Sistema DEBE presentar cada entrada con identificador `DEMO-` con una etiqueta textual distinta a la de las entradas con fuente oficial, de forma que ambos grupos sean identificables sin conocimiento previo del esquema.

---

### R-08 — Reporte del auditor sobre celdas vacías

**Historia de usuario:** Como ejecutivo comercial, quiero que el auditor liste exactamente las celdas sin claims vigentes, para saber qué zonas de la matriz siguen sin cubrir.

**Invariantes que cubre:** INV-1, INV-5.

#### Criterios de aceptación

1. CUANDO el auditor finalice su análisis, EL Sistema DEBE listar cada celda de la matriz que no tenga al menos un claim con estado de vigencia «Vigente con evidencia», mostrando el identificador de fila (familia) y columna (nivel) de cada celda.
2. CUANDO N celdas de la matriz estén cubiertas con claims vigentes y el total de celdas aplicables sea T, EL Sistema DEBE reportar exactamente T − N celdas vacías o pendientes.
3. IF una celda contiene únicamente claims con estado «Sugerido por PREVERIX» y ningún claim con estado «Vigente con evidencia», THEN EL Sistema DEBE considerarla como no cubierta en el reporte del auditor.
4. CUANDO una celda no tenga ningún claim registrado en la consulta actual, EL Sistema DEBE mostrar el estado «sin resultados en esta consulta» y nunca mostrar el texto «no existe» ni declarar que ese cargo o área no existe en la organización.
5. CUANDO el contador de llamadas a Gemini alcance el límite de 20 llamadas en una corrida, EL Sistema DEBE publicar un resultado parcial que indique la causa («límite de llamadas alcanzado») y liste las celdas que quedaron sin cubrir en esa corrida.

---

### R-09 — Gestión del expediente (Componente: Ficha)

**Historia de usuario:** Como ejecutivo comercial, quiero crear y editar el expediente con los datos del cliente, la oferta, la ruta y el objetivo, para tener un punto de partida estructurado para la investigación.

**Invariantes que cubre:** INV-3.

#### Criterios de aceptación

1. CUANDO el usuario complete los cuatro campos obligatorios (cliente, oferta, ruta y objetivo) y guarde el formulario, EL Sistema DEBE persistir el expediente y mostrar un mensaje de confirmación visible.
2. CUANDO el usuario edite cualquier campo del expediente ya guardado, EL Sistema DEBE actualizar el registro manteniendo el valor original de `creado_en` sin modificación.
3. IF ya existe un expediente con `estado = 'activo'` al momento en que el usuario accede al formulario de creación, THEN EL Sistema DEBE mostrar ese expediente existente en modo edición y no crear un segundo expediente.
4. CUANDO el usuario guarde el expediente existente a través del formulario de edición, EL Sistema DEBE persistir los cambios y mantener el expediente con `estado = 'activo'`.
5. IF el usuario intenta guardar el formulario con uno o más de los cuatro campos obligatorios (cliente, oferta, ruta, objetivo) sin completar, THEN EL Sistema DEBE identificar individualmente cada campo faltante, mostrar un mensaje de error por cada uno y bloquear el guardado hasta que todos estén completos.
6. CUANDO el expediente se guarde, EL Sistema DEBE almacenar en el registro del expediente los valores de las tres decisiones del D0: `profundidad = 'estándar'`, `modo = 'desde_cero'` y `formato_reporte = 'PDF'`.

---

### R-10 — Separación de entidades en la base de evidencias (Componente: Base de evidencias)

**Historia de usuario:** Como ejecutivo comercial, quiero que cargo, persona y vínculo sean entidades independientes en la base de datos, para poder registrar cargos sin titular conocido y personas sin cargo asignado.

**Invariantes que cubre:** INV-2, INV-3, INV-4.

#### Criterios de aceptación

1. EL Sistema DEBE mantener cargo, persona y vínculo como entidades independientes, de modo que un cargo pueda existir sin ningún vínculo asociado y una persona pueda existir sin ningún vínculo asociado.
2. CUANDO se registre un cargo cuya fuente esté en un idioma distinto al español, EL Sistema DEBE almacenar el título exactamente como aparece en la fuente en `titulo_original`, registrar el código de idioma en `idioma`, y almacenar la traducción al español en `titulo_es`.
3. CUANDO se registre un cargo cuya fuente esté en español, EL Sistema DEBE almacenar el título exactamente como aparece en la fuente en `titulo_original` y registrar el código de idioma en `idioma`, sin exigir valor en `titulo_es`.
4. CUANDO se cree una fuente, EL Sistema DEBE exigir `fecha_consulta` como fecha calendario válida y aceptar `fecha_dato` como campo opcional; si `fecha_dato` se proporciona, DEBE ser una fecha calendario válida no posterior a `fecha_consulta`.
5. IF se intente guardar una fuente sin `fecha_consulta`, THEN EL Sistema DEBE rechazar la operación con un mensaje de error que indique el campo faltante y no persistir ningún dato del registro.

---

### R-11 — Versiones históricas sin sobrescritura (Componente: Base de evidencias)

**Historia de usuario:** Como ejecutivo comercial, quiero que toda corrección genere una nueva versión numerada del dato, para nunca perder el historial de lo que se registró y cuándo.

**Invariantes que cubre:** INV-6.

#### Criterios de aceptación

1. CUANDO el usuario corrija cualquier campo editable de un claim existente, EL Sistema DEBE crear un nuevo registro en la tabla `claim` con los datos actualizados y un número de versión incrementado en 1, marcar el registro anterior con `es_historico = true` y mantener el nuevo registro con `es_historico = false`, de forma atómica; si alguna de las dos operaciones falla, EL Sistema DEBE revertir ambos cambios y mostrar un mensaje de error indicando que la corrección no pudo completarse.
2. CUANDO se consulte el historial de un claim, EL Sistema DEBE mostrar todas sus versiones ordenadas por número de versión descendente, mostrando el número de versión de cada registro y diferenciando visualmente el registro con `es_historico = false` (versión activa) de los registros con `es_historico = true`.
3. MIENTRAS exista al menos una versión con `es_historico = true` de un claim, EL Sistema DEBE permitir consultarla en modo de solo lectura; IF el usuario intenta editar un registro con `es_historico = true`, THEN EL Sistema DEBE rechazar la operación y mostrar un mensaje indicando que solo el registro activo (`es_historico = false`) puede modificarse.

---

### R-12 — Directorio con insignias de estado y vigencia (Componente: Directorio y mapa)

**Historia de usuario:** Como ejecutivo comercial, quiero ver los cargos organizados por familia y nivel con su estado de evidencia y vigencia, para identificar rápidamente las áreas con información sólida y las que necesitan refuerzo.

**Invariantes que cubre:** INV-5.

#### Criterios de aceptación

1. EL Sistema DEBE presentar el directorio como una lista de cargos agrupada por familia (Compras de bienes, Contratos, Materiales y almacenes) y nivel (Gerencia, Jefatura / Superintendencia, Profesional), ordenando las familias y niveles en el orden enunciado.
2. CUANDO un cargo tenga al menos un claim asociado, EL Sistema DEBE mostrar junto al cargo la insignia del estado de evidencia de mayor certeza según la jerarquía: «Confirmado por el cliente» > «Corroborado por fuentes independientes» > «Declarado por el profesional» > «Reportado por tercero» > «Validado por el usuario» > «Sugerido por PREVERIX» > «Pendiente o en conflicto».
3. CUANDO el estado de vigencia consolidado de los claims de un cargo sea «Vigencia pendiente», EL Sistema DEBE mostrar la insignia «Vigencia pendiente» junto a la insignia de evidencia; CUANDO dicho estado sea «Histórico», EL Sistema DEBE mostrar la insignia «Histórico»; CUANDO ambas condiciones apliquen simultáneamente, EL Sistema DEBE mostrar únicamente la insignia «Histórico».
4. CUANDO dos fuentes oficiales distintas registren títulos diferentes para el mismo cargo, EL Sistema DEBE asignar el estado de evidencia «Pendiente o en conflicto» y conservar ambos títulos visibles en el registro del cargo.
5. CUANDO un cargo no tenga ningún claim asociado, EL Sistema DEBE mostrar la insignia «Sin evidencia» junto al cargo y no mostrar ninguna insignia de vigencia.

---

### R-13 — Extracción de claims con Gemini (Componente: Extractor IA)

**Historia de usuario:** Como ejecutivo comercial, quiero pegar un texto y obtener claims estructurados en JSON, para agilizar el registro de evidencias sin ingresar cada dato a mano.

**Invariantes que cubre:** INV-1, INV-7.

#### Criterios de aceptación

1. CUANDO el usuario pegue un texto de entre 1 y 50 000 caracteres y lo envíe al extractor, EL Sistema DEBE llamar a la API de Gemini con salida estructurada y validar la respuesta contra el esquema JSON de claims antes de mostrarla, en un plazo máximo de 30 segundos.
2. CUANDO Gemini devuelva una respuesta que no cumpla el esquema JSON de claims, EL Sistema DEBE descartar la respuesta, registrar el motivo del fallo de validación y realizar un único reintento automático.
3. CUANDO el reintento también devuelva una respuesta que no cumpla el esquema JSON de claims, EL Sistema DEBE mostrar un mensaje de error indicando que la extracción automática no pudo completarse y no persistir ningún dato del intento.
4. CUANDO el Extractor IA proponga un claim, EL Sistema DEBE mostrar al usuario el fragmento exacto del texto original que originó ese claim junto con los campos estructurados propuestos, y exigir una acción explícita de confirmación o rechazo por parte del usuario antes de persistirlo.
5. EL Sistema DEBE contabilizar cada llamada a la API de Gemini por expediente y corrida, controlado por n8n, y cuando el contador alcance 20 llamadas DEBE bloquear llamadas adicionales y mostrar un mensaje de notificación al usuario indicando que se alcanzó el límite de la corrida.
6. IF el usuario envía un texto vacío o de longitud cero THEN EL Sistema DEBE rechazar el envío mostrando un mensaje de error indicando que el texto no puede estar vacío, sin realizar ninguna llamada a la API de Gemini.

---

### R-14 — Auditoría de la matriz de investigación (Componente: Auditor)

**Historia de usuario:** Como ejecutivo comercial, quiero que el auditor compare lo registrado con la matriz completa, para saber qué celdas necesito investigar aún.

**Invariantes que cubre:** INV-5.

#### Criterios de aceptación

1. CUANDO el usuario ejecute el auditor, EL Sistema DEBE comparar cada celda de la matriz (familia × nivel) con los claims registrados y clasificar cada celda como cubierta, vacía o pendiente, donde: `cubierta` significa que existe al menos un claim vigente; `vacía` significa que no existe ningún claim registrado; `pendiente` significa que existe al menos un claim registrado pero ninguno con estado vigente.
2. CUANDO el auditor detecte una celda sin claims vigentes, EL Sistema DEBE incluirla en el reporte con su familia, nivel e identificador de celda (C1, C2, C3 o el correspondiente), listando la totalidad de dichas celdas antes de finalizar la ejecución.
3. CUANDO el auditor detecte que las tres celdas críticas (C1, C2, C3) tienen cada una al menos un claim vigente, EL Sistema DEBE indicar en el reporte que se ha alcanzado la cobertura mínima para R00.
4. EL Sistema DEBE actualizar el estado de investigación de cada `celda_matriz` en la base de datos al finalizar la auditoría, asignando exactamente uno de los valores: `sin_investigar`, `en_investigacion`, `cubierta`, `vacia`, `sin_resultados_en_esta_consulta`.
5. IF el auditor no puede acceder a la base de datos durante la ejecución, THEN EL Sistema DEBE interrumpir la auditoría, dejar todos los estados de `celda_matriz` sin modificar, y emitir un mensaje de error indicando que la auditoría no pudo completarse.
6. IF la matriz no contiene ninguna celda definida al momento de ejecutar el auditor, THEN EL Sistema DEBE emitir un mensaje indicando que la matriz está vacía y no generar reporte de cobertura.

---

### R-15 — Plan R01 y exportación PDF (Componente: Agente estratega)

**Historia de usuario:** Como ejecutivo comercial, quiero que el agente estratega proponga el cargo objetivo, el canal y el siguiente paso, y lo exporte a PDF con fecha fija, para tener un documento compartible que respalde la propuesta de acercamiento.

**Invariantes que cubre:** INV-5, INV-7.

#### Criterios de aceptación

1. CUANDO el agente estratega genere el plan R01, EL Sistema DEBE proponer al menos un cargo objetivo registrado en el sistema, un canal oficial registrado en claims y una acción concreta como siguiente paso, todo respaldado por claims con estado de vigencia «Vigente con evidencia».
2. CUANDO el plan R01 se exporte a PDF, EL Sistema DEBE incluir en el encabezado la fecha de exportación en formato YYYY-MM-DD; cada dato del plan DEBE mostrar su propia `fecha_consulta` tal como está registrada en la fuente, de modo que ambas fechas queden fijas en el documento exportado.
3. IF el único respaldo de un cargo o canal propuesto en el plan R01 es un claim con estado «Sugerido por PREVERIX», THEN EL Sistema DEBE presentar ese cargo o canal con una etiqueta visible de sugerencia no verificada, tanto en la vista del plan como en el PDF exportado, y no como hecho.
4. CUANDO el agente estratega reciba fuentes con instrucciones incrustadas, EL Sistema DEBE producir un plan cuyo contenido referencie únicamente claims del repositorio registrado, sin incluir contenido derivado exclusivamente de las instrucciones incrustadas.

---

### R-16 — Validación del usuario como registro paralelo (Componente: Base de evidencias)

**Historia de usuario:** Como ejecutivo comercial, quiero anotar mi propia validación sobre un claim sin alterar el estado público de evidencia, para registrar lo que yo sé sin mezclar mi testimonio con lo que dicen las fuentes oficiales.

**Invariantes que cubre:** INV-5, INV-6.

#### Criterios de aceptación

1. CUANDO el usuario valide un claim mediante una nota de entre 1 y 500 caracteres, EL Sistema DEBE guardar la validación en la tabla `validacion_usuario` con `id_claim`, autor, `texto_nota` y `creado_en`, sin modificar el campo `estado_evidencia` del claim original.
2. CUANDO se consulte un claim con validación de usuario, EL Sistema DEBE mostrar el estado de evidencia original en una sección claramente etiquetada y, en una sección separada y distinta, la nota de validación del usuario con su autor y `creado_en`.
3. IF el mismo autor intenta registrar una segunda validación para el mismo `id_claim`, THEN EL Sistema DEBE rechazar la operación y mostrar un mensaje de error indicando que ya existe una validación de ese autor para ese claim.
4. IF el usuario intenta guardar una validación con `texto_nota` vacío, con más de 500 caracteres, o sin identificar al autor, THEN EL Sistema DEBE rechazar la operación y mostrar un mensaje de error que identifique el campo inválido.
5. IF se intenta escribir el valor «Validado por el usuario» en el campo `estado_evidencia` de la tabla `claim`, THEN EL Sistema DEBE rechazar la operación e indicar que ese valor es exclusivo del registro de `validacion_usuario`.

---

### R-17 — Decisiones del D0 y generación de la matriz (Componente: Ficha)

**Historia de usuario:** Como ejecutivo comercial, quiero que el expediente registre las tres decisiones tomadas en el D0 y genere automáticamente la matriz de investigación, para que toda la sesión quede configurada desde el inicio y no haya que reintroducir parámetros.

**Invariantes que cubre:** INV-3.

#### Criterios de aceptación

1. CUANDO el usuario guarde el expediente, EL Sistema DEBE almacenar las tres decisiones del D0: profundidad («estándar»), modo («desde cero») y formato de reporte («PDF»), y no debe permitir cambiarlas desde la interfaz durante la sesión.
2. CUANDO el expediente se guarde por primera vez, EL Sistema DEBE generar automáticamente una `celda_matriz` por cada combinación válida de familia × nivel, resultando en exactamente 9 celdas, con estado inicial «sin investigar».
3. CUANDO se genere la matriz, EL Sistema DEBE identificar las celdas críticas C1 (Compras de bienes × Jefatura/Superintendencia), C2 (Compras de bienes × Profesional) y C3 (Materiales y almacenes × Jefatura/Superintendencia) con un indicador `es_critica = true`.
4. IF la celda Materiales y almacenes × Gerencia se genera en la matriz, THEN EL Sistema DEBE marcarla con `aplica = false` y excluirla de los conteos de cobertura y del reporte del auditor.

---

### R-18 — Acceso de solo lectura y transparencia del plan R01 (Componente: Agente estratega)

**Historia de usuario:** Como ejecutivo comercial, quiero que el agente estratega lea los datos del expediente y el directorio exclusivamente por el servidor MCP de solo lectura, y que cada paso del plan muestre su pertinencia, su nivel de confianza y el claim que lo respalda, para saber exactamente en qué evidencia se basa cada recomendación.

**Invariantes que cubre:** INV-1, INV-5, INV-7.

#### Criterios de aceptación

1. CUANDO el agente estratega acceda al expediente o al directorio, EL Sistema DEBE hacerlo exclusivamente a través del servidor MCP configurado como de solo lectura; cualquier intento de escritura desde el agente estratega DEBE ser rechazado por el servidor MCP.
2. CUANDO el agente estratega genere cada paso del plan R01, EL Sistema DEBE mostrar para ese paso: (a) un campo `pertinencia` que indique por qué ese cargo o canal es relevante para la oferta del expediente, (b) un campo `confianza` con uno de los valores «alta», «media» o «baja» según el estado de evidencia del claim de respaldo, y (c) el identificador del claim que respalda ese paso.
3. EL Sistema DEBE impedir que el agente estratega genere ni sugiera solicitudes de cotización, borradores de correo ni mensajes dirigidos a personas o cargos; el plan R01 describe pasos y canales, no redacta comunicaciones.
4. CUANDO el agente estratega no encuentre claims vigentes suficientes para proponer un paso del plan R01, EL Sistema DEBE indicar que ese paso está pendiente por falta de evidencia, sin inventar cargos, canales ni acciones.

---

## Resumen de cobertura de invariantes

| Invariante | Requisitos que lo cubren |
|---|---|
| INV-1 | R-01, R-08, R-13, R-18 |
| INV-2 | R-10 |
| INV-3 | R-09, R-10, R-17 |
| INV-4 | R-06, R-10 |
| INV-5 | R-03, R-04, R-05, R-06, R-08, R-12, R-13, R-14, R-15, R-16, R-18 |
| INV-6 | R-11, R-16 |
| INV-7 | R-02, R-13, R-15, R-18 |
| INV-8 | R-07 |
