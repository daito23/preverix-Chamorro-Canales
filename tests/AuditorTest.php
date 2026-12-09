<?php
// PREVERIX · Pruebas del auditor de vacíos (reglas fijas, sin base y sin IA).

use PHPUnit\Framework\TestCase;

final class AuditorTest extends TestCase
{
    private function afirmacion(string $estado, string $vigencia = 'Vigencia pendiente'): array
    {
        return ['estado_evidencia' => $estado, 'estado_vigencia' => $vigencia];
    }

    public function test_celda_sin_afirmaciones_es_sin_evidencia(): void
    {
        $this->assertSame(ESTADO_SIN, estado_de_celda(true, []));
    }

    public function test_celda_solo_con_sugeridas_o_pendientes_es_solo_sugerida(): void
    {
        $afirmaciones = [$this->afirmacion('Sugerido por PREVERIX'), $this->afirmacion('Pendiente o en conflicto')];
        $this->assertSame(ESTADO_SUGERIDA, estado_de_celda(true, $afirmaciones));
    }

    public function test_celda_con_confirmado_vigente_es_con_evidencia_del_cliente(): void
    {
        $afirmaciones = [$this->afirmacion('Reportado por tercero'),
                         $this->afirmacion('Confirmado por el cliente', 'Vigente con evidencia')];
        $this->assertSame(ESTADO_CLIENTE, estado_de_celda(true, $afirmaciones));
    }

    public function test_celda_con_tercero_o_confirmado_sin_vigencia_es_parcial(): void
    {
        $this->assertSame(ESTADO_PARCIAL, estado_de_celda(true, [$this->afirmacion('Reportado por tercero')]));
        $this->assertSame(ESTADO_PARCIAL, estado_de_celda(true, [$this->afirmacion('Confirmado por el cliente', 'Vigencia pendiente')]));
        $this->assertSame(ESTADO_NO_APLICA, estado_de_celda(false, []));
    }

    public function test_todas_las_celdas_cubiertas_dan_la_frase_de_cierre_textual(): void
    {
        $estados = array_merge(array_fill(0, 8, ESTADO_CLIENTE), [ESTADO_NO_APLICA]);
        $this->assertSame(
            'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos',
            cierre_de_auditoria($estados)
        );
        $this->assertStringNotContainsStringIgnoringCase('cobertura total', cierre_de_auditoria($estados));
    }

    public function test_con_un_vacio_no_hay_frase_de_cierre(): void
    {
        $this->assertNull(cierre_de_auditoria([ESTADO_CLIENTE, ESTADO_PARCIAL, ESTADO_NO_APLICA]));
    }
}
