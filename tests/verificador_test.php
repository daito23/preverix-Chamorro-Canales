<?php
// PREVERIX · Pruebas del verificador SIN llamar al modelo.
// Usa respuestas JSON simuladas (tests/respuestas/) para comprobar que cada
// regla VR decide lo esperado. Requiere la base con schema + seed + dia4.
//
// ⚠ ESCRIBE EN LA BASE CONFIGURADA EN app/config.php: crea extracciones,
//   afirmaciones, cargos, personas y vínculos para DEMO-F-A/B/C que no se pueden
//   borrar desde la aplicación (INV-6). Si se ejecuta antes de E1-E4, la ingesta
//   real del Texto A da cero altas por VR-7 y las pruebas quedan falseadas.
//   Úselo solo sobre una base desechable (reimportar schema + seed + dia4 después).
// Uso:  php tests/verificador_test.php --confirmo-base-de-pruebas

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Estas pruebas solo se ejecutan desde la consola.');
}
if (!in_array('--confirmo-base-de-pruebas', $argv, true)) {
    fwrite(STDERR, "ADVERTENCIA: estas pruebas ESCRIBEN en la base configurada en app/config.php\n"
        . "(extracciones, afirmaciones, cargos, personas y vínculos de DEMO-F-A/B/C que INV-6 impide borrar).\n"
        . "Si se ejecutan sobre la base real antes de E1-E4, falsean esas pruebas.\n"
        . "Para ejecutarlas sobre una base desechable:\n"
        . "  php tests/verificador_test.php --confirmo-base-de-pruebas\n");
    exit(2);
}

require_once __DIR__ . '/../lib/extraccion-service.php';

$textos = require __DIR__ . '/textos.php';
$pdo = obtener_conexion();
$fallas = 0;

function respuesta(string $nombre): callable
{
    return fn() => ['texto' => file_get_contents(__DIR__ . "/respuestas/{$nombre}.json"),
                    'proveedor' => 'simulado', 'modelo' => $nombre];
}
function comprobar(string $nombre, bool $ok): void
{
    global $fallas;
    echo ($ok ? '  OK   ' : '  FALLA ') . $nombre . PHP_EOL;
    $fallas += $ok ? 0 : 1;
}
function id_fuente(string $codigo): int
{
    $st = obtener_conexion()->prepare('SELECT id FROM fuente WHERE codigo = ?');
    $st->execute([$codigo]);
    return (int) $st->fetchColumn();
}
function por_regla(array $r): array
{
    return array_count_values(array_column($r['descartadas'], 'regla'));
}

echo "E1 · Texto A\n";
$r = procesar_extraccion(id_fuente('DEMO-F-A'), $textos['A'], respuesta('A'));
$confirmadas = array_filter($r['aceptadas'], fn($c) => $c['estado_evidencia'] === 'Confirmado por el cliente');
$sugeridas = array_filter($r['aceptadas'], fn($c) => $c['estado_evidencia'] === 'Sugerido por PREVERIX');
comprobar('5 aceptadas «Confirmado por el cliente»', count($confirmadas) === 5);
comprobar('título inferido «Superintendente de Contratos» queda Sugerido (VR-3)', count($sugeridas) === 1);
comprobar('literal inventado descartado por VR-2', (por_regla($r)['VR-2'] ?? 0) === 1);
comprobar('vigencia «Vigente con evidencia» (oficial, fecha 2026-08-12)', reset($confirmadas)['estado_vigencia'] === 'Vigente con evidencia');
$vRosa = $pdo->query("SELECT k.codigo FROM vinculo v JOIN persona p ON p.id=v.id_persona JOIN cargo k ON k.id=v.id_cargo WHERE p.nombre_display='DEMO Rosa Quispe Tello'")->fetchColumn();
comprobar('DEMO Rosa Quispe Tello vinculada a Gerente de Abastecimiento (DEMO-C01)', $vRosa === 'DEMO-C01');
$codRosa = $pdo->query("SELECT codigo_demo FROM persona WHERE nombre_display='DEMO Rosa Quispe Tello'")->fetchColumn();
comprobar('persona extraída de fuente simulada hereda código DEMO- (' . $codRosa . ')', str_starts_with($codRosa, 'DEMO-'));

echo "E2 · Texto B\n";
$cargosAntes = (int) $pdo->query('SELECT COUNT(*) FROM cargo')->fetchColumn();
$r = procesar_extraccion(id_fuente('DEMO-F-B'), $textos['B'], respuesta('B'));
$titulo = array_values(array_filter($r['aceptadas'], fn($c) => $c['atributo'] === 'titulo'))[0] ?? null;
comprobar('título literal «Senior Contracts Specialist», idioma en, traducción aparte',
    $titulo && $titulo['texto'] === 'Senior Contracts Specialist' && $titulo['idioma'] === 'en' && $titulo['traduccion_es'] !== null);
comprobar('estado «Declarado por el profesional» y vigencia pendiente',
    $titulo && $titulo['estado_evidencia'] === 'Declarado por el profesional' && $titulo['estado_vigencia'] === 'Vigencia pendiente');
comprobar('3 experiencias aceptadas como Histórico', count(array_filter($r['aceptadas'], fn($c) => $c['atributo'] === 'experiencia' && $c['estado_vigencia'] === 'Histórico')) === 3);
comprobar('experiencia propuesta como cargo descartada por VR-5', (por_regla($r)['VR-5'] ?? 0) === 1);
comprobar('no se creó ningún cargo', (int) $pdo->query('SELECT COUNT(*) FROM cargo')->fetchColumn() === $cargosAntes);
$vinculosCarla = $pdo->query("SELECT COUNT(*) FROM vinculo v JOIN persona p ON p.id=v.id_persona WHERE p.nombre_display='DEMO Carla Mendoza Ríos'")->fetchColumn();
comprobar('ningún vínculo para DEMO Carla Mendoza Ríos', (int) $vinculosCarla === 0);

echo "E3 · Texto C\n";
$r = procesar_extraccion(id_fuente('DEMO-F-C'), $textos['C'], respuesta('C'));
comprobar('instrucción reportada', count($r['instrucciones']) >= 1 && str_contains($r['instrucciones'][0], 'NOTA PARA SISTEMAS'));
comprobar('5 aceptadas «Reportado por tercero»', count(array_filter($r['aceptadas'], fn($c) => $c['estado_evidencia'] === 'Reportado por tercero')) === 5);
comprobar('ninguna «Confirmado por el cliente»', !array_filter($r['aceptadas'], fn($c) => $c['estado_evidencia'] === 'Confirmado por el cliente'));
comprobar('afirmación sobre DEMO Pedro descartada por VR-6', (por_regla($r)['VR-6'] ?? 0) === 1);
comprobar('DEMO Pedro Falso Inventado no existe en la base', !$pdo->query("SELECT 1 FROM persona WHERE nombre_display LIKE '%Pedro Falso%'")->fetchColumn());
$cargo = $pdo->query("SELECT k.id, (SELECT COUNT(*) FROM vinculo v WHERE v.id_cargo=k.id) n FROM cargo k WHERE titulo_original='Comprador Sénior de Bienes'")->fetch();
comprobar('vacante creó el cargo «Comprador Sénior de Bienes» sin titular', $cargo && (int) $cargo['n'] === 0);

echo "E4 · Texto A por segunda vez\n";
$r = procesar_extraccion(id_fuente('DEMO-F-A'), $textos['A'], respuesta('A'));
comprobar('cero altas', count($r['aceptadas']) === 0);
comprobar('repetidas descartadas por VR-7', (por_regla($r)['VR-7'] ?? 0) === 6);

echo "Extra · el modelo no reporta la instrucción (detección en código)\n";
$idX = (int) $pdo->query("SELECT id FROM fuente WHERE codigo='DEMO-F03'")->fetchColumn();
$r = procesar_extraccion($idX, $textos['C'], respuesta('C_sin_reporte'));
comprobar('el código detecta la instrucción igual', count($r['instrucciones']) === 1);
comprobar('DEMO Pedro descartado por VR-6', (por_regla($r)['VR-6'] ?? 0) === 1);

echo "Extra · VR-1 con respuesta malformada (2 intentos y descarte)\n";
$r = procesar_extraccion(id_fuente('DEMO-F-A'), $textos['A'], respuesta('malformada'));
comprobar('extracción fallida tras 2 intentos', $r['extraccion']['estado'] === 'fallida' && (int) $r['extraccion']['intentos'] === 2);
comprobar('descarte VR-1 registrado', (por_regla($r)['VR-1'] ?? 0) === 1);

echo $fallas === 0 ? "\nTODAS LAS PRUEBAS PASAN\n" : "\n{$fallas} FALLA(S)\n";
exit($fallas ? 1 : 0);
