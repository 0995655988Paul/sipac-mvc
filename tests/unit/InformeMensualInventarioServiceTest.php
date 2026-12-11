<?php

namespace Tests\Unit;

use App\Calculos\InformeMensualInventarioService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;

class InformeMensualInventarioServiceTest extends CIUnitTestCase
{
    private BaseConnection $conexion;
    private InformeMensualInventarioService $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conexion = db_connect(['DBDriver' => 'SQLite3', 'database' => ':memory:', 'DBPrefix' => '', 'DBDebug' => true], false);
        $this->conexion->query('CREATE TABLE ordenes_compra (id INTEGER PRIMARY KEY, fecha_emision TEXT, estado TEXT, total NUMERIC)');
        $this->conexion->query('CREATE TABLE productos (id INTEGER PRIMARY KEY,codigo TEXT,nombre TEXT,unidad TEXT,activo BOOLEAN)');
        $this->conexion->query('CREATE TABLE movimientos_inventario (id INTEGER PRIMARY KEY,producto_id INTEGER,fecha TEXT,tipo TEXT,cantidad INTEGER)');
        $this->servicio = new InformeMensualInventarioService($this->conexion);
    }

    protected function tearDown(): void
    {
        $this->conexion->close();
        parent::tearDown();
    }

    public function testComprasPorEmisionExcluyenCanceladasYOtrosAnios(): void
    {
        foreach ([['2026-12-01',100.10,'EMITIDA'], ['2026-12-31',0.20,'EMITIDA'], ['2026-11-30',20,'RECIBIDA'],
            ['2026-12-15',500,'CANCELADA'], ['2025-12-31',999,'EMITIDA'], ['2027-01-01',999,'EMITIDA']] as [$fecha,$total,$estado]) {
            $this->conexion->table('ordenes_compra')->insert(['fecha_emision'=>$fecha,'total'=>$total,'estado'=>$estado]);
        }
        $r = $this->servicio->generar('2026-12');
        self::assertCount(12, $r['mensuales']);
        self::assertEquals(100.30, $r['total_mes']);
        self::assertSame(2, $r['ordenes_mes']);
        self::assertEquals(120.30, $r['total_anual']);
        self::assertSame(3, $r['ordenes_anuales']);
        self::assertEquals(0, $r['mensuales'][0]['total']);
        self::assertEquals(20, $r['mensuales'][10]['total']);
    }

    public function testConsumosAgrupadosPorMaterialMantienenInactivosYUnidades(): void
    {
        $this->conexion->table('productos')->insertBatch([
            ['id'=>1,'codigo'=>'PAPEL','nombre'=>'Papel','unidad'=>'resmas','activo'=>false],
            ['id'=>2,'codigo'=>'TINTA','nombre'=>'Tinta','unidad'=>'cartuchos','activo'=>true],
        ]);
        foreach ([[1,'2024-02-01','consumo',5], [1,'2024-02-29','consumo',15], [2,'2024-02-10','consumo',3],
            [1,'2024-01-31','consumo',99], [1,'2024-03-01','consumo',99],
            [1,'2024-02-05','entrada',900], [1,'2024-02-06','ajuste',900]] as [$producto,$fecha,$tipo,$cantidad]) {
            $this->conexion->table('movimientos_inventario')->insert(['producto_id'=>$producto,'fecha'=>$fecha,'tipo'=>$tipo,'cantidad'=>$cantidad]);
        }
        $r = $this->servicio->generar('2024-02');
        self::assertCount(2, $r['consumos']);
        self::assertEquals(20, $r['consumos'][0]['cantidad']);
        self::assertEquals(2, $r['consumos'][0]['registros']);
        self::assertEquals(0, $r['consumos'][0]['activo']);
        self::assertSame('resmas', $r['consumos'][0]['unidad']);
        self::assertEquals(3, $r['consumos'][1]['cantidad']);
        self::assertSame('cartuchos', $r['consumos'][1]['unidad']);
    }

    public function testMesSinDatosNoUsaReferenciasSimuladas(): void
    {
        $r = $this->servicio->generar('2026-01');
        self::assertSame([], $r['consumos']);
        self::assertEquals(0, $r['total_mes']);
        self::assertSame(0, $r['ordenes_mes']);
    }

    public function testRechazaMesInvalido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->servicio->generar('2026-13');
    }
}
