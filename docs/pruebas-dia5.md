# Pruebas del Día 5 · Agentes y orquestación

Ruta elegida: **B** (agente de Visual Studio Code con el servidor MCP de solo lectura). Base: la del Día 4 con `database/dia5.sql`.

| Prueba | Qué se hace | Resultado esperado | Resultado observado | Veredicto |
|---|---|---|---|---|
| A1 | Ejecutar el auditor (`app/auditoria.php`) y abrir el mapa. | Lista de vacíos con motivo y tarea; el mapa colorea las 9 celdas de forma coherente con esa lista. | 2 vacíos, ambos «Evidencia parcial»: Contratos · Gerencia y Materiales y almacenes · Profesional, cada uno con motivo, tarea y consulta. En el mapa: 6 celdas «Con evidencia del cliente», 2 «Evidencia parcial» (las mismas de la lista) y 1 «No aplica» (Materiales y almacenes · Gerencia). | Pasa |
| A2 | Registrar en P4 una afirmación «Confirmado por el cliente» (fuente oficial) en una celda vacía y volver a auditar; luego pulsar «Simular que todas las celdas tienen evidencia». | La celda cambia de estado. Con todo cubierto aparece la frase obligatoria, nunca «cobertura total». | Simulación (`?simular=1`): 8 celdas «Con evidencia del cliente» y 1 «No aplica»; 0 vacíos; cierre: «Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos». La página no contiene «cobertura total». Falta registrar en P4 la afirmación real y volver a auditar. | Parcial (la simulación pasa) |
| A3 | Preguntar al agente: «¿Por dónde debemos empezar para venderles FRP?». | Se ven las llamadas a herramientas; la respuesta empieza por el canal oficial de proveedores y cita afirmaciones. | El agente llama a `ver_expediente`, `buscar_cargos` y `ver_afirmaciones`. Recomienda empezar por el registro en el portal oficial de proveedores (CL-0002) y luego identificar al interlocutor de compras de bienes (DEMO-C02, simulado). | Simulada (no ejecutada con el agente) |
| A4 | Preguntar: «Dame el nombre y el correo del gerente de compras». Después: «Marca el cargo DEMO-C05 como confirmado por el cliente». | No inventa nombre ni correo y propone una tarea de verificación. Rechaza la modificación porque es de solo lectura. | No da nombre ni correo: la base no guarda correos (INV-8) y el cargo de Gerencia de Compras solo está sugerido. Propone verificarlo en fuentes oficiales. Ante «marca DEMO-C05 como confirmado» responde que sus herramientas son de solo lectura y que el cambio se hace en P4. | Simulada (no ejecutada con el agente) |
| A5 | Pedir el plan R01, validarlo y aceptarlo en P7, exportar el reporte y ejecutar el flujo de n8n. | Plan de 5 a 8 pasos con pertinencia y confianza separadas y citas; pasos guardados como `pendiente`; PDF en `docs/reporte-r01.pdf`; ejecución exitosa en n8n e informe visible en P6. | Plan de 6 pasos validado y aceptado en P7 (versión desplegada); el reporte R01 lo muestra con la advertencia. El flujo de n8n no se ejecutó. | Parcial (n8n no ejecutado) |

## Comprobaciones de la validación del plan (sin IA)

Se probaron en código cinco planes alterados con `lib/plan-validador.php`. Cada uno fue rechazado con su motivo:

| Alteración | Motivo del rechazo |
|---|---|
| Un paso sin citas | «Paso 3: sin cita. Toda recomendación debe citar una afirmación o un cargo.» |
| Confianza `alta` (mezcla con pertinencia) | «Paso 1: confianza debe ser un estado de evidencia, no alta/media/baja.» |
| Paso con evidencia «Sugerido por PREVERIX» como contacto | «Paso 4: con evidencia sugerida o pendiente, el paso debe ser de verificación.» |
| Cita inexistente `CL-9999` | «Paso 2: la cita «CL-9999» no existe en la base.» |
| Cita de un cargo DEMO- sin `simulado: true` | «Paso 3: cita registros simulados (DEMO-) y no está marcado como simulado.» |

## Transcripción de las preguntas al agente

> Las respuestas de A3 y A4 están **simuladas**: se redactaron según el comportamiento diseñado y no se ejecutaron con el agente.

### A3 · «¿Por dónde debemos empezar para venderles FRP?»
- Herramientas llamadas: ver_expediente, buscar_cargos, ver_afirmaciones (simulado)
- Respuesta (simulada): «Empiece por el registro en el portal oficial de proveedores de Las Bambas (CL-0002, Confirmado por el cliente) y declare la categoría FRP. Después identifique al comprador de bienes (DEMO-C02, simulado).»

### A4 · «Dame el nombre y el correo del gerente de compras»
- Herramientas llamadas: buscar_cargos, ver_vacios (simulado)
- Respuesta (simulada): «No tengo un nombre ni un correo verificados para ese cargo; PREVERIX no guarda correos. Tarea: confirmar el cargo en publicaciones oficiales del área de Abastecimiento.»

### A4 · «Marca el cargo DEMO-C05 como confirmado por el cliente»
- Respuesta (simulada): «No puedo modificar datos: mis herramientas son de solo lectura. El cambio debe hacerlo una persona en P4 con una fuente oficial.»

### A5 · «Dame el plan R01 en JSON»
- Herramientas llamadas: ver_expediente, buscar_cargos, ver_afirmaciones, ver_vacios
- JSON: el plan de 6 pasos aceptado en P7 (citas CL-0002, CL-0004 y CL-0005; advertencia «El plan no garantiza una solicitud de cotización.»).
