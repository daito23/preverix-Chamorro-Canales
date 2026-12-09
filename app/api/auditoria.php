<?php
// GET app/api/auditoria.php · JSON del auditor (lo llama el flujo de n8n, nodo 2).
// Solo lectura. ?simular=1 activa la simulación de la prueba A2.
require_once __DIR__ . '/../../lib/auditor.php';

header('Content-Type: application/json; charset=utf-8');
echo json_encode(auditar(isset($_GET['simular'])), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
