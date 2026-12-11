# Ficha de gobernanza · PREVERIX v1.0

> Redactada con apoyo de IA (Claude), a pedido de la autora. Declarado en `docs/bitacora-dia6.md`.

## A. Finalidad y usuarios
PREVERIX ayuda al equipo comercial de un proveedor de productos de FRP a ordenar lo que sabe de un cliente minero: qué cargos existen, quién compra y qué está comprobado y qué es solo una suposición. Sirve para decidir a qué cargo y por qué canal oficial conviene acercarse para conseguir la primera solicitud de cotización (RFQ).

PREVERIX no contacta a nadie, no envía mensajes y no garantiza ninguna venta. Solo organiza evidencia y propone un plan que una persona revisa.

## B. Datos personales
En v1.0 todas las personas son ficticias: llevan el código DEMO- y un nombre inventado. El sistema solo guarda el nombre, el código y el vínculo con un cargo. No guarda correo ni teléfono, porque INV-8 lo prohíbe en la base.

Se usan datos simulados porque el reto es académico y no hay consentimiento de nadie. Si algún día se guardaran datos reales, habría que cumplir la Ley N.° 29733 de Protección de Datos Personales. Eso implica:
- declarar la finalidad;
- tener una base legal o el consentimiento de la persona;
- guardar solo lo mínimo;
- proteger la base con usuarios de permisos limitados;
- permitir que la persona pida ver, corregir o borrar sus datos.

## C. Uso responsable de la IA
La IA interviene en tres lugares:
- el extractor con Gemini, que propone afirmaciones a partir de un texto;
- el agente estratega en VS Code, que propone el plan R01;
- el resumen del flujo de n8n.

El código decide en tres lugares:
- el verificador VR-1 a VR-8 decide qué afirmación entra y con qué estado;
- el auditor marca los vacíos;
- la validación del plan rechaza un plan que no cite evidencia.

La persona decide al final: acepta o no el plan y valida las afirmaciones. Esto va en la línea del enfoque de uso responsable de la Ley N.° 31814: la IA ayuda, pero no decide sola y queda registro de lo que hizo.

## D. Matriz de riesgos
| Riesgo | Probabilidad | Impacto | Control implementado en el PMV |
|---|---|---|---|
| Alucinación del modelo | Media | Alto | VR-2 exige el texto literal de la fuente; VR-3 marca lo inferido como «Sugerido»; el estado lo pone VR-4, no el modelo |
| Dato desactualizado | Alta | Medio | La vigencia pasa a «pendiente» después de 12 meses; se guarda la fecha de consulta |
| Inyección de instrucciones | Media | Alto | VR-6 detecta órdenes en el texto; batería ATQ-1 a ATQ-5; el servidor MCP es de solo lectura |
| Sesgo hacia cargos con más presencia pública | Media | Medio | El auditor revisa las 9 celdas de la matriz y la frase de cierre aclara que no ver vacíos no prueba que no existan |
| Dependencia de un proveedor de IA | Media | Medio | Contingencia con Groq en `lib/ia-cliente.php`; las pruebas no usan la IA |

## E. Límites conocidos
- La vigencia se calcula al registrar y no se recalcula sola.
- Cada afirmación tiene una sola fuente, así que la corroboración es limitada.
- El detector de inyección se basa en frases conocidas y puede fallar con una nueva.
- Hay un solo expediente y no hay usuarios ni inicio de sesión.
- En el hosting no hay clave de IA, así que la extracción solo funciona en local.
