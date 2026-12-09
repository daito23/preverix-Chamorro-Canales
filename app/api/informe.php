<?php
// POST app/api/informe.php · Guarda el resumen de auditoría que envía n8n (nodo 5).
// Cuerpo JSON: {"resumen": "texto", "origen": "n8n"}
// Reglas: máximo 1000 caracteres; el texto se guarda como DATO (nunca se ejecuta ni
// se interpreta como instrucción) y se muestra siempre escapado.
require_once __DIR__ . '/../../lib/conexion.php';

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'error' => 'Use POST.']));
}
$datos = json_decode(file_get_contents('php://input') ?: '', true);
$texto = is_array($datos) ? trim((string) ($datos['resumen'] ?? '')) : '';
$origen = is_array($datos) ? mb_substr(preg_replace('/[^\w\- ]/u', '', (string) ($datos['origen'] ?? 'n8n')), 0, 40) : 'n8n';

if ($texto === '') {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'error' => 'Falta el campo resumen.']));
}
if (mb_strlen($texto) > 1000) {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'error' => 'El resumen supera los 1000 caracteres.'], JSON_UNESCAPED_UNICODE));
}
$pdo = obtener_conexion();
$pdo->prepare('INSERT INTO informe (texto, origen) VALUES (?, ?)')->execute([$texto, $origen ?: 'n8n']);
echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'guardado_en' => date('Y-m-d H:i:s')]);
