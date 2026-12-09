<?php

namespace Tests\Unit;

use App\Calculos\AnalisisPresupuestarioService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AnalisisPresupuestarioServiceTest extends TestCase
{
    public static function limites(): array
    {
        return [
            'margen' => [1000, 100, 50, 'MARGEN', 850, true],
            'umbral exacto' => [1000, 650, 150, 'REVISAR', 200, true],
            'agotado exacto' => [1000, 650, 350, 'AGOTADO', 0, true],
            'un centavo de exceso' => [1000, 650, 350.01, 'EXCEDIDO', -0.01, false],
            'sin presupuesto' => [0, 0, 0, 'SIN_PRESUPUESTO', 0, false],
            'centavos sin error binario' => [0.30, 0.10, 0.20, 'AGOTADO', 0, true],
        ];
    }

    #[DataProvider('limites')]
    public function testPresupuestoYCentavos(float $autorizado, float $anterior, float $compra,
        string $estado, float $saldo, bool $permite): void
    {
        $resultado = AnalisisPresupuestarioService::evaluar($autorizado, $anterior, $compra, []);
        self::assertSame($estado, $resultado['estado']);
        self::assertEquals($saldo, $resultado['saldo']);
        self::assertSame($permite, $resultado['puede_aprobar']);
    }

    public function testUnAumentoHistoricoNoProhibeLaCompra(): void
    {
        $r = AnalisisPresupuestarioService::evaluar(1000, 0, 150, [['importe' => 100]]);
        self::assertSame('REVISAR', $r['estado']);
        self::assertEquals(50, $r['variacion_historica_pct']);
        self::assertTrue($r['puede_aprobar']);
    }

    public function testUmbralHistoricoYConfiguracion(): void
    {
        $historial = [['importe' => 100]];
        self::assertSame('MARGEN', AnalisisPresupuestarioService::evaluar(1000, 0, 120, $historial)['estado']);
        self::assertSame('REVISAR', AnalisisPresupuestarioService::evaluar(1000, 0, 120.01, $historial)['estado']);
        self::assertSame('MARGEN', AnalisisPresupuestarioService::evaluar(1000, 0, 120.01, $historial, 90, 30)['estado']);
    }

    public function testNoConvierteMesesAusentesEnCero(): void
    {
        $r = AnalisisPresupuestarioService::evaluar(1000, 100, 50, [['importe' => null], ['importe' => 200]]);
        self::assertSame(1, $r['periodos_comparados']);
        self::assertEquals(200, $r['promedio_historico']);
        self::assertEquals(-25, $r['variacion_historica_pct']);
    }

    public function testPromedioCeroNoDividePorCero(): void
    {
        $r = AnalisisPresupuestarioService::evaluar(1000, 0, 50, [['importe' => 0]]);
        self::assertEquals(0, $r['promedio_historico']);
        self::assertEquals(50, $r['diferencia_historica']);
        self::assertNull($r['variacion_historica_pct']);
    }

    public function testSinHistoriaNoInventaUnaVariacion(): void
    {
        $r = AnalisisPresupuestarioService::evaluar(1000, 0, 50, [['importe' => null]]);
        self::assertNull($r['promedio_historico']);
        self::assertNull($r['variacion_historica_pct']);
        self::assertSame(0, $r['periodos_comparados']);
    }

    public function testExcesoTienePrioridadSobreAlertaHistorica(): void
    {
        $r = AnalisisPresupuestarioService::evaluar(100, 90, 20, [['importe' => 1]]);
        self::assertSame('EXCEDIDO', $r['estado']);
        self::assertFalse($r['puede_aprobar']);
    }

    public function testRechazaImportesNegativos(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AnalisisPresupuestarioService::evaluar(1000, -10, 50, []);
    }
}
