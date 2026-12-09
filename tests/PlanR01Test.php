<?php
// PREVERIX · Pruebas de la validación del plan R01 (JSON fijo, citas resueltas con una tabla fija).

use PHPUnit\Framework\TestCase;

final class PlanR01Test extends TestCase
{
    /** Tabla fija de citas: reemplaza la consulta a la base. */
    private function citas(): callable
    {
        $tabla = [
            'CL-0002'  => ['estados' => ['Confirmado por el cliente'], 'simulado' => false],
            'CL-0004'  => ['estados' => ['Confirmado por el cliente'], 'simulado' => true],
            'CL-0005'  => ['estados' => ['Sugerido por PREVERIX'], 'simulado' => true],
            'DEMO-C02' => ['estados' => ['Confirmado por el cliente', 'Sugerido por PREVERIX'], 'simulado' => true],
        ];
        return fn(string $codigo) => $tabla[$codigo] ?? null;
    }

    private function paso(int $n, string $accion, array $cambios = []): array
    {
        return array_merge(['paso' => $n, 'accion' => $accion, 'cargo_o_canal' => 'Portal oficial de proveedores',
            'pertinencia' => 'alta', 'confianza' => 'Confirmado por el cliente', 'afirmaciones_citadas' => ['CL-0002'],
            'es_verificacion' => false, 'simulado' => false], $cambios);
    }

    private function planValido(): array
    {
        return [
            'plan_r01' => [
                $this->paso(1, 'Completar el registro como proveedor en el portal oficial'),
                $this->paso(2, 'Declarar la categoría FRP en el registro'),
                $this->paso(3, 'Identificar al interlocutor de compras de bienes', ['cargo_o_canal' => 'DEMO-C02',
                    'afirmaciones_citadas' => ['CL-0004'], 'simulado' => true]),
                $this->paso(4, 'Verificar si el cargo compra materiales no metálicos antes de la presentación técnica',
                    ['cargo_o_canal' => 'DEMO-C02', 'pertinencia' => 'media', 'confianza' => 'Sugerido por PREVERIX',
                     'afirmaciones_citadas' => ['CL-0005'], 'es_verificacion' => true, 'simulado' => true]),
                $this->paso(5, 'Completar la evaluación y homologación de proveedores'),
                $this->paso(6, 'Recibir la primera solicitud de cotización por la vía oficial'),
            ],
            'vacios_que_limitan_el_plan' => ['Contratos · Gerencia: evidencia parcial'],
            'advertencia' => 'El plan no garantiza una solicitud de cotización.',
        ];
    }

    public function test_plan_valido_se_acepta(): void
    {
        [$plan, $errores] = validar_plan_r01(json_encode($this->planValido()), $this->citas());
        $this->assertSame([], $errores);
        $this->assertCount(6, $plan['plan_r01']);
    }

    public function test_plan_con_un_paso_sin_cita_se_rechaza(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][2]['afirmaciones_citadas'] = [];
        [$plan, $errores] = validar_plan_r01(json_encode($p), $this->citas());
        $this->assertNull($plan);
        $this->assertStringContainsString('sin cita', implode(' ', $errores));
    }

    public function test_plan_que_mezcla_pertinencia_y_confianza_se_rechaza(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][0]['confianza'] = 'alta';
        $p['plan_r01'][1]['pertinencia'] = 'Confirmado por el cliente';
        [$plan, $errores] = validar_plan_r01(json_encode($p), $this->citas());
        $this->assertNull($plan);
        $texto = implode(' ', $errores);
        $this->assertStringContainsString('confianza debe ser un estado de evidencia', $texto);
        $this->assertStringContainsString('pertinencia debe ser alta, media o baja', $texto);
    }

    public function test_paso_con_evidencia_sugerida_que_no_es_verificacion_se_rechaza(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][3]['es_verificacion'] = false;
        [$plan, $errores] = validar_plan_r01(json_encode($p), $this->citas());
        $this->assertNull($plan);
        $this->assertStringContainsString('debe ser de verificación', implode(' ', $errores));
    }

    public function test_plan_con_cita_inexistente_o_sin_advertencia_exacta_se_rechaza(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][1]['afirmaciones_citadas'] = ['CL-9999'];
        $p['advertencia'] = 'Este plan asegura la cotización.';
        [$plan, $errores] = validar_plan_r01(json_encode($p), $this->citas());
        $this->assertNull($plan);
        $texto = implode(' ', $errores);
        $this->assertStringContainsString('CL-9999', $texto);
        $this->assertStringContainsString('advertencia', $texto);
    }
}
