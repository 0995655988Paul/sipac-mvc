<?php

namespace App\Calculos;

use CodeIgniter\Database\BaseConnection;
use Config\AnalisisPresupuestario;
use DateTimeImmutable;
use InvalidArgumentException;

/** Reúne órdenes registradas y referencias simuladas sin mezclarlas en un promedio. */
final class InformePresupuestarioService
{
    private BaseConnection $db;
    private AnalisisPresupuestario $config;

    public function __construct(?BaseConnection $db = null, ?AnalisisPresupuestario $config = null)
    {
        $this->db = $db ?? db_connect();
        $this->config = $config ?? config(AnalisisPresupuestario::class);
        if ($this->config->mesesHistoricos < 1 || $this->config->mesesHistoricos > 12) {
            throw new InvalidArgumentException('Configura entre 1 y 12 meses de comparación.');
        }
    }

    public function paraPlan(array $plan, float $importePlan, ?DateTimeImmutable $fecha = null): array
    {
        if ($plan['estado'] === 'APROBADO') {
            $guardado = $this->db->table('analisis_presupuestarios')->where('plan_id', $plan['id'])->get()->getRowArray();
            if ($guardado !== null) {
                return json_decode($guardado['resultado_json'], true, 512, JSON_THROW_ON_ERROR);
            }
        }
        $fecha ??= new DateTimeImmutable();
        $presupuesto = $this->db->table('presupuestos')->where('id', $plan['presupuesto_id'])->get()->getRowArray();
        if ($presupuesto === null) {
            throw new InvalidArgumentException('El presupuesto del plan no existe.');
        }
        $consulta = $this->db->table('ordenes_compra')->where('presupuesto_id', $presupuesto['id'])->where('estado !=', 'CANCELADA');
        if ($plan['estado'] === 'APROBADO') {
            // Los planes anteriores a este informe muestran el saldo actual, sin duplicar su orden.
            $consulta->where('plan_id !=', $plan['id']);
            $importePlan = (float) $this->db->table('ordenes_compra')->selectSum('total')->where('plan_id', $plan['id'])
                ->where('estado !=', 'CANCELADA')->get()->getRow('total');
        }
        $anterior = (float) $consulta->selectSum('total')->get()->getRow('total');
        $historia = $this->historial($presupuesto['periodo'], $fecha);
        return self::resultado((float) $presupuesto['monto_autorizado'], $anterior, $importePlan, $historia,
            $this->config, $fecha, $plan['estado'] === 'APROBADO' ? 'ACTUAL' : 'PROYECCION', $presupuesto['periodo']);
    }

    public function historial(string $periodo, DateTimeImmutable $fecha): array
    {
        if (! preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $periodo)) {
            throw new InvalidArgumentException('Periodo presupuestario inválido.');
        }
        $inicio = new DateTimeImmutable($periodo . '-01');
        $parcial = $periodo === $fecha->format('Y-m');
        $dia = $parcial ? (int) $fecha->format('j') : null;
        $registrado = [];
        $simulado = [];
        $hayOrdenes = false;
        $hayEjemplos = false;
        for ($mes = 1; $mes <= $this->config->mesesHistoricos; $mes++) {
            $pasado = $inicio->modify('-' . $mes . ' months');
            $limiteDia = $dia === null ? (int) $pasado->format('t') : min($dia, (int) $pasado->format('t'));
            $limite = $pasado->setDate((int) $pasado->format('Y'), (int) $pasado->format('m'), $limiteDia)->format('Y-m-d');
            $base = ['periodo' => $pasado->format('Y-m'), 'hasta' => $limite];
            $presupuesto = $this->db->table('presupuestos')->where('periodo', $base['periodo'])->get()->getRowArray();
            $importe = null;
            if ($presupuesto !== null) {
                $ordenes = $this->db->table('ordenes_compra')->where('presupuesto_id', $presupuesto['id'])
                    ->where('estado !=', 'CANCELADA')->get()->getResultArray();
                $hayOrdenes = $hayOrdenes || $ordenes !== [];
                $importe = 0.0;
                foreach ($ordenes as $orden) {
                    if ($orden['fecha_emision'] <= $limite) {
                        $importe += (float) $orden['total'];
                    }
                }
            }
            $registrado[] = $base + ['importe' => $importe === null ? null : round($importe, 2), 'origen' => $importe === null ? 'SIN_DATOS' : 'REGISTRADO'];
            $referencias = $this->db->table('referencias_presupuestarias')->where('origen', 'SIMULADO')
                ->where('fecha >=', $pasado->format('Y-m-01'))->where('fecha <=', $pasado->format('Y-m-t'))
                ->get()->getResultArray();
            $hayEjemplos = $hayEjemplos || $referencias !== [];
            $importe = $referencias === [] ? null : 0.0;
            foreach ($referencias as $referencia) {
                if ($referencia['fecha'] <= $limite) {
                    $importe += (float) $referencia['monto'];
                }
            }
            $simulado[] = $base + ['importe' => $importe === null ? null : round($importe, 2), 'origen' => $importe === null ? 'SIN_DATOS' : 'SIMULADO'];
        }
        $usarSimulados = ! $hayOrdenes && $hayEjemplos;
        return ['filas' => $usarSimulados ? $simulado : $registrado,
            'origen' => $usarSimulados ? 'SIMULADO' : 'REGISTRADO', 'dia_corte' => $dia,
            'alcance' => $parcial ? 'MISMO_DIA' : 'MESES_COMPLETOS'];
    }

    private static function resultado(float $autorizado, float $anterior, float $importePlan, array $historia,
        AnalisisPresupuestario $config, DateTimeImmutable $fecha, string $tipo, string $periodo): array
    {
        return AnalisisPresupuestarioService::evaluar($autorizado, $anterior, $importePlan, $historia['filas'],
            $config->usoAlertaPorcentaje, $config->variacionAlertaPorcentaje) + [
                'tipo' => $tipo, 'fecha_analisis' => $fecha->format('Y-m-d H:i:s'), 'periodo' => $periodo,
                'origen_historial' => $historia['origen'], 'dia_corte' => $historia['dia_corte'], 'alcance' => $historia['alcance'],
            ];
    }
}
