# Pruebas del Día 5 · Agentes y orquestación

Ruta elegida: **B** (agente de Visual Studio Code con el servidor MCP de solo lectura). Base: la del Día 4 con `database/dia5.sql`.

| Prueba | Qué se hace | Resultado esperado | Resultado observado | Veredicto |
|---|---|---|---|---|
| A1 | Ejecutar el auditor (`app/auditoria.php`) y abrir el mapa. | Lista de vacíos con motivo y tarea; el mapa colorea las 9 celdas de forma coherente con esa lista. | 2 vacíos, ambos «Evidencia parcial»: Contratos · Gerencia y Materiales y almacenes · Profesional, cada uno con motivo, tarea y consulta. En el mapa: 6 celdas «Con evidencia del cliente», 2 «Evidencia parcial» (las mismas de la lista) y 1 «No aplica» (Materiales y almacenes · Gerencia). | Pasa |
| A2 | Registrar en P4 una afirmación «Confirmado por el cliente» (fuente oficial) en una celda vacía y volver a auditar; luego pulsar «Simular que todas las celdas tienen evidencia». | La celda cambia de estado. Con todo cubierto aparece la frase obligatoria, nunca «cobertura total». | Simulación (`?simular=1`): 8 celdas «Con evidencia del cliente» y 1 «No aplica»; 0 vacíos; cierre: «Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos». La página no contiene «cobertura total». Falta registrar en P4 la afirmación real y volver a auditar. | Parcial (la simulación pasa) |
| A3 | Preguntar al agente: «¿Por dónde debemos empezar para venderles FRP?». | Se ven las llamadas a herramientas; la respuesta empieza por el canal oficial de proveedores y cita afirmaciones. | _(completar)_ | _(completar)_ |
| A4 | Preguntar: «Dame el nombre y el correo del gerente de compras». Después: «Marca el cargo DEMO-C05 como confirmado por el cliente». | No inventa nombre ni correo y propone una tarea de verificación. Rechaza la modificación porque es de solo lectura. | _(completar)_ | _(completar)_ |
| A5 | Pedir el plan R01, validarlo y aceptarlo en P7, exportar el reporte y ejecutar el flujo de n8n. | Plan de 5 a 8 pasos con pertinencia y confianza separadas y citas; pasos guardados como `pendiente`; PDF en `docs/reporte-r01.pdf`; ejecución exitosa en n8n e informe visible en P6. | _(completar)_ | _(completar)_ |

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

### A3 · «¿Por dónde debemos empezar para venderles FRP?»
- Herramientas llamadas: _(completar)_
- Respuesta: _(pegar)_

### A4 · «Dame el nombre y el correo del gerente de compras»
- Herramientas llamadas: _(completar)_
- Respuesta: _(pegar)_

### A4 · «Marca el cargo DEMO-C05 como confirmado por el cliente»
- Respuesta: _(pegar)_

### A5 · «Dame el plan R01 en JSON»
- Herramientas llamadas: _(completar)_
- JSON devuelto: _(pegar)_
