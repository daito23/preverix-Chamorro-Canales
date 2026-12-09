# Ficha de gobernanza · PREVERIX v1.0

> **La autora redacta esta ficha SIN IA** (Documento 6, sección 9). Después puede pedir una revisión a la IA y registrar esa consulta en `docs/bitacora-dia6.md`.
> Máximo dos páginas. Cada bloque habla de PREVERIX y de sus controles reales. Solo se citan normas leídas, sin inventar números de artículo.
> Borre estas guías al terminar.

## A. Finalidad y usuarios
_Guía: ¿para qué sirve PREVERIX? ¿Quién lo usa (el equipo comercial del proveedor de FRP)? ¿Qué decisiones apoya (a qué cargo y por qué canal dirigirse para llegar a la primera RFQ)? ¿Qué NO hace (no garantiza ventas, no contacta a nadie, no envía mensajes)?_

## B. Datos personales
_Guía: ¿qué datos de personas guarda el PMV (nombre ficticio, código DEMO-, vínculo con un cargo; sin correo ni teléfono, por INV-8)? ¿Por qué todos son simulados en v1.0? Para tratar datos reales conforme a la Ley N.° 29733, ¿qué haría falta en finalidad, consentimiento o base legal, minimización, seguridad y derechos del titular?_

## C. Uso responsable de la IA
_Guía: ¿dónde interviene la IA (extractor con Gemini, agente estratega en VS Code, resumen de n8n)? ¿Dónde decide el código (verificador VR-1 a VR-8, auditor, validación del plan)? ¿Dónde decide la persona (aceptar el plan, validar una afirmación)? ¿Cómo se relaciona con el enfoque de uso responsable de la Ley N.° 31814?_

## D. Matriz de riesgos
| Riesgo | Probabilidad | Impacto | Control implementado en el PMV |
|---|---|---|---|
| Alucinación del modelo | | | |
| Dato desactualizado | | | |
| Inyección de instrucciones | | | |
| Sesgo hacia cargos con más presencia pública | | | |
| Dependencia de un proveedor de IA | | | |

_Guía de controles reales: VR-2 literalidad, VR-3 «Sugerido» para inferencias, VR-4 estado según la fuente, vigencia de 12 meses, VR-6 y la batería ATQ, frase de cierre del auditor, contingencia Groq en `lib/ia-cliente.php`, servidor MCP de solo lectura._

## E. Límites conocidos
_Guía: ¿qué no resuelve todavía el PMV? Por ejemplo, que la vigencia no se recalcula sola, que la corroboración usa una sola fuente por afirmación, que el detector de inyección se basa en frases conocidas, que hay un solo expediente y que no hay usuarios ni autenticación._
