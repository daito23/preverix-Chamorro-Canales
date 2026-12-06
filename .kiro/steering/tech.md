---
inclusion: always
---
# Stack obligatorio

| Capa | Tecnología |
|---|---|
| Aplicación web | PHP y MySQL sobre XAMPP; HTML, CSS y JavaScript sin frameworks |
| Inteligencia artificial | API de Gemini con salida estructurada en JSON |
| Acceso del agente a los datos | Servidor MCP en Python, de solo lectura |
| Orquestación | n8n |
| Versiones y diagramas | GitHub; diagramas en Mermaid dentro de los archivos .md |

## Restricciones
- PROHIBIDO proponer otras tecnologías: nada de React, Vue, Angular, Node.js, Laravel, PostgreSQL,
  MongoDB, Firebase ni otros modelos de IA.
- PHP sin frameworks; acceso a MySQL con PDO y consultas preparadas.
- MySQL con motor InnoDB, claves foráneas, restricciones NOT NULL / CHECK y codificación utf8mb4.
- Las claves de API van en un archivo `.env`, que está en `.gitignore`. Nunca en el código ni en el repositorio.
- Gemini responde siempre en JSON (salida estructurada con esquema) que se valida en PHP antes de mostrarlo o guardarlo.
- El servidor MCP solo ejecuta consultas SELECT con un usuario MySQL de solo lectura; no inserta, actualiza ni borra.
- n8n orquesta las llamadas a los componentes de IA y controla el presupuesto de llamadas.
- Diagramas solo en Mermaid, nunca como imagen.
