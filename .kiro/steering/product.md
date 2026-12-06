---
inclusion: always
---
# Producto: PREVERIX — Motor de inteligencia comercial B2B (PMV)

## Problema
Un fabricante de rejillas, plataformas y tuberías de FRP quiere venderle a Minera Las Bambas, pero no sabe
qué área usa, especifica o compra su producto ni por dónde registrarse; buscar en internet le da nombres
sueltos, sin fuente ni fecha.

## Usuario
El ejecutivo comercial del proveedor.

## Éxito
- R00 «Conocer la organización»: al menos un cargo o canal oficial pertinente, con evidencia y fecha.
- R01 «Conseguir mi primera cotización»: la primera RFQ recibida por la vía oficial del cliente.
- R00 termina y empieza R01 cuando una celda de prioridad alta tiene un cargo o canal confirmado.
- No cuenta: cerrar una venta, juntar nombres sin evidencia, enviar mensajes no solicitados ni suponer
  quién decide la compra por su jerarquía.

## Ficha del expediente
| Campo | Valor |
|---|---|
| Sector | Minería |
| Cliente objetivo | Minera Las Bambas (Perú), corporativo y operaciones |
| Oferta | Productos de FRP / PRFV: rejillas, plataformas y tuberías |
| Relación actual | Nunca le ha vendido |
| Área de interés | Logística, compras, abastecimiento, contratos, materiales y almacenes |
| Idiomas | Español e inglés |
| Profundidad | Estándar (seis días y solo fuentes oficiales no alcanzan para una investigación ampliada) |
| Modo | Desde cero |
| Formato del reporte | PDF exportado desde la app (fácil de compartir; deja fija la fecha de la consulta) |

## Matriz de investigación (familia × nivel)
- Familias: Compras de bienes, Contratos, Materiales y almacenes.
- Niveles: Gerencia, Jefatura / superintendencia, Profesional.
- Celdas críticas: C1 Compras de bienes · jefatura; C2 Compras de bienes · profesional;
  C3 Materiales y almacenes · jefatura. Materiales y almacenes · gerencia: no aplica.

## Los seis componentes del PMV (alcance único)
1. Ficha: formulario PHP que crea y edita el expediente (cliente, oferta, ruta, objetivo).
2. Base de evidencias: MySQL con tablas separadas de cargo, persona, vínculo, claim (afirmación) y fuente (dos fechas).
3. Directorio y mapa: lista de cargos por familia y nivel, con insignia de estado y vigencia.
4. Extractor IA: Gemini recibe un texto pegado y devuelve claims en JSON validado con un esquema.
5. Auditor: compara la matriz con lo registrado y lista las celdas vacías o pendientes.
6. Agente estratega: propone el plan R01 (cargo, canal, siguiente paso) y exporta el PDF.

## Fuera de alcance (no especificar ni construir)
- Varios expedientes a la vez (la regla del reto limita a un solo cliente).
- Reversión de versiones desde la interfaz (solo se garantiza que nada se sobrescribe).
- Organigrama gráfico interactivo.
- Lectura automática de URL o PDF (es búsqueda automática).
- Puntaje de calidad por fuente.
- Redacción y envío de correos; envío automático de mensajes.
- Búsqueda automática masiva, redes sociales, cuentas de varios clientes y pagos.
