<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Referencias académicas: nunca crea presupuestos, pagos ni órdenes de compra. */
class HistorialPresupuestarioSeeder extends Seeder
{
    public function run()
    {
        $periodo = (string) env('SIPAC_HISTORIAL_PERIODO', date('Y-m'));
        if (! preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $periodo)) {
            throw new InvalidArgumentException('SIPAC_HISTORIAL_PERIODO debe usar AAAA-MM.');
        }
        $inicio = new DateTimeImmutable($periodo . '-01');
        $this->db->transBegin();
        try {
            foreach ([1 => 900.0, 2 => 800.0, 3 => 1000.0] as $mes => $monto) {
                $pasado = $inicio->modify('-' . $mes . ' months');
                foreach ([1, 5, 15, 25] as $dia) {
                    $fecha = $pasado->setDate((int) $pasado->format('Y'), (int) $pasado->format('m'), $dia)->format('Y-m-d');
                    if ($this->db->table('referencias_presupuestarias')->where('fecha', $fecha)->where('origen', 'SIMULADO')->countAllResults() === 0) {
                        $this->db->table('referencias_presupuestarias')->insert(['fecha' => $fecha, 'monto' => $monto / 4,
                            'origen' => 'SIMULADO', 'descripcion' => 'Referencia académica de compras · datos simulados']);
                    }
                }
            }
            if (! $this->db->transStatus()) {
                throw new RuntimeException('No se pudieron cargar las referencias de demostración.');
            }
            $this->db->transCommit();
        } catch (Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }
}
