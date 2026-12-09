<?php

namespace Tests\Unit;

use App\Calculos\InformePresupuestarioService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\AnalisisPresupuestario;
use DateTimeImmutable;

class InformePresupuestarioServiceTest extends CIUnitTestCase
{
    private BaseConnection $conexion;
    private InformePresupuestarioService $informe;

    protected function setUp(): void
    {
        parent::setUp();
        // Conexión explícita en memoria: nunca utiliza la base local ni Neon.
        $this->conexion = db_connect(['DBDriver' => 'SQLite3', 'database' => ':memory:', 'DBPrefix' => '', 'DBDebug' => true], false);
        $this->conexion->query('CREATE TABLE presupuestos (id INTEGER PRIMARY KEY, periodo TEXT, monto_autorizado NUMERIC)');
        $this->conexion->query('CREATE TABLE ordenes_compra (id INTEGER PRIMARY KEY, presupuesto_id INTEGER, plan_id INTEGER, fecha_emision TEXT, estado TEXT, total NUMERIC)');
        $this->conexion->query('CREATE TABLE referencias_presupuestarias (fecha TEXT, monto NUMERIC, origen TEXT)');
        $this->conexion->query('CREATE TABLE analisis_presupuestarios (plan_id INTEGER, resultado_json TEXT)');
        $this->informe = new InformePresupuestarioService($this->conexion, new AnalisisPresupuestario());
    }

    protected function tearDown(): void
    {
        $this->conexion->close();
        parent::tearDown();
    }

    public function testSimuladosRespetanElDiaDeCorte(): void
    {
        $this->referencia('2026-11-05', 100);
        $this->referencia('2026-11-15', 900);
        $r = $this->informe->historial('2026-12', new DateTimeImmutable('2026-12-09'));
        self::assertSame('SIMULADO', $r['origen']);
        self::assertEquals(100, $r['filas'][0]['importe']);
        self::assertSame('2026-11-09', $r['filas'][0]['hasta']);
        self::assertNull($r['filas'][1]['importe']);
    }

    public function testPriorizaOrdenesYNoMezclaSimulados(): void
    {
        $this->presupuesto(1, '2026-11');
        $this->orden(1, 1, 1, '2026-11-05', 50);
        $this->orden(2, 1, 1, '2026-11-15', 100);
        $this->orden(3, 1, 1, '2026-11-03', 999, 'CANCELADA');
        $this->referencia('2026-11-05', 1000);
        $this->referencia('2026-10-05', 1000);
        $r = $this->informe->historial('2026-12', new DateTimeImmutable('2026-12-09'));
        self::assertSame('REGISTRADO', $r['origen']);
        self::assertEquals(50, $r['filas'][0]['importe']);
        self::assertNull($r['filas'][1]['importe']);
    }

    public function testOrdenPosteriorAlCorteDaCeroRegistrado(): void
    {
        $this->presupuesto(1, '2026-11');
        $this->orden(1, 1, 1, '2026-11-20', 100);
        $this->referencia('2026-11-05', 999);
        $r = $this->informe->historial('2026-12', new DateTimeImmutable('2026-12-09'));
        self::assertSame('REGISTRADO', $r['origen']);
        self::assertEquals(0, $r['filas'][0]['importe']);
    }

    public function testMesCortoYAnioBisiesto(): void
    {
        $r = $this->informe->historial('2026-03', new DateTimeImmutable('2026-03-31'));
        self::assertSame('2026-02-28', $r['filas'][0]['hasta']);
        $r = $this->informe->historial('2024-03', new DateTimeImmutable('2024-03-31'));
        self::assertSame('2024-02-29', $r['filas'][0]['hasta']);
    }

    public function testCambioDeAnio(): void
    {
        $r = $this->informe->historial('2026-01', new DateTimeImmutable('2026-01-09'));
        self::assertSame('2025-12', $r['filas'][0]['periodo']);
        self::assertSame('2025-12-09', $r['filas'][0]['hasta']);
    }

    public function testPresupuestoFuturoComparaMesesCompletos(): void
    {
        $r = $this->informe->historial('2027-01', new DateTimeImmutable('2026-12-09'));
        self::assertSame('MESES_COMPLETOS', $r['alcance']);
        self::assertNull($r['dia_corte']);
        self::assertSame('2026-12-31', $r['filas'][0]['hasta']);
    }

    public function testPresupuestoSinOrdenesEsCeroNoMesAusente(): void
    {
        $this->presupuesto(1, '2026-11');
        $r = $this->informe->historial('2026-12', new DateTimeImmutable('2026-12-09'));
        self::assertEquals(0, $r['filas'][0]['importe']);
        self::assertNull($r['filas'][1]['importe']);
    }

    public function testPlanAntiguoNoDuplicaSuCompromiso(): void
    {
        $this->presupuesto(1, '2026-12');
        $this->orden(1, 1, 7, '2026-12-01', 50);
        $this->orden(2, 1, 8, '2026-12-01', 100);
        $this->orden(3, 1, 8, '2026-12-01', 999, 'CANCELADA');
        $r = $this->informe->paraPlan(['id' => 7, 'presupuesto_id' => 1, 'estado' => 'APROBADO'], 50, new DateTimeImmutable('2026-12-09'));
        self::assertSame('ACTUAL', $r['tipo']);
        self::assertEquals(150, $r['comprometido_resultante']);
        self::assertEquals(850, $r['saldo']);
        self::assertSame(0, $this->conexion->table('analisis_presupuestarios')->countAllResults());
    }

    public function testInformeAprobadoConservaSuEvidencia(): void
    {
        $guardado = ['tipo' => 'APROBACION', 'saldo' => 900, 'historial' => [['importe' => 50]]];
        $this->conexion->table('analisis_presupuestarios')->insert(['plan_id' => 7, 'resultado_json' => json_encode($guardado)]);
        $r = $this->informe->paraPlan(['id' => 7, 'presupuesto_id' => 1, 'estado' => 'APROBADO'], 5000, new DateTimeImmutable('2029-12-31'));
        self::assertSame($guardado, $r);
    }

    private function presupuesto(int $id, string $periodo): void
    {
        $this->conexion->table('presupuestos')->insert(['id' => $id, 'periodo' => $periodo, 'monto_autorizado' => 1000]);
    }

    private function referencia(string $fecha, float $monto): void
    {
        $this->conexion->table('referencias_presupuestarias')->insert(['fecha' => $fecha, 'monto' => $monto, 'origen' => 'SIMULADO']);
    }

    private function orden(int $id, int $presupuesto, int $plan, string $fecha, float $total, string $estado = 'EMITIDA'): void
    {
        $this->conexion->table('ordenes_compra')->insert(['id' => $id, 'presupuesto_id' => $presupuesto, 'plan_id' => $plan,
            'fecha_emision' => $fecha, 'estado' => $estado, 'total' => $total]);
    }
}
