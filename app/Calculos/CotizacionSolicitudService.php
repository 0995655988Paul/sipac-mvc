<?php

namespace App\Calculos;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;

/** Convierte la demanda de un departamento en un borrador del mismo circuito de compra. */
final class CotizacionSolicitudService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function detalles(int $solicitudId): array
    {
        return $this->db->table('detalles_solicitud d')->select('d.*,p.codigo,p.nombre,p.unidad,p.stock_seguridad,p.prioridad')
            ->select('CASE WHEN p.activo THEN 1 ELSE 0 END AS producto_activo', false)
            ->join('productos p', 'p.id = d.producto_id')->where('d.solicitud_id', $solicitudId)->orderBy('d.id')->get()->getResultArray();
    }

    public function opciones(array $detalles): array
    {
        if ($detalles === []) {
            return [];
        }
        $ofertas = $this->db->table('detalle_cotizaciones dc')
            ->select('dc.*,c.proveedor_id,c.fecha_emision,c.valida_hasta,c.estado,c.origen,p.razon_social,p.identificacion_fiscal')
            ->join('cotizaciones c', 'c.id = dc.cotizacion_id')->join('proveedores p', 'p.id = c.proveedor_id')
            ->whereIn('dc.producto_id', array_column($detalles, 'producto_id'))->where('p.activo', true)
            ->where('c.estado', 'VIGENTE')->where('c.fecha_emision <=', date('Y-m-d'))->where('c.valida_hasta >=', date('Y-m-d'))
            ->get()->getResultArray();
        usort($ofertas, static fn ($a, $b) => ((float) $a['precio_unitario'] + (float) $a['costo_adicional_unitario'])
            <=> ((float) $b['precio_unitario'] + (float) $b['costo_adicional_unitario']) ?: (int) $a['plazo_dias'] <=> (int) $b['plazo_dias']);
        $resultado = [];
        foreach ($ofertas as $oferta) {
            $resultado[(int) $oferta['producto_id']][] = $oferta;
        }
        return $resultado;
    }

    public function porPlan(int $planId): ?array
    {
        return $this->db->table('cotizaciones_solicitud')->where('plan_id', $planId)->get()->getRowArray();
    }

    public function paraSolicitud(int $solicitudId): ?array
    {
        $fila = $this->db->table('cotizaciones_solicitud cs')->select('cs.*,p.estado,b.periodo,p.parametros_json')
            ->join('planes_compra p', 'p.id = cs.plan_id')->join('presupuestos b', 'b.id = p.presupuesto_id')
            ->where('cs.solicitud_id', $solicitudId)->get()->getRowArray();
        if ($fila === null) {
            return null;
        }
        if ($fila['resultado_json'] !== null) {
            return json_decode($fila['resultado_json'], true, 512, JSON_THROW_ON_ERROR);
        }
        $originales = array_column($this->detalles($solicitudId), 'cantidad', 'producto_id');
        $parametros = json_decode($fila['parametros_json'], true, 512, JSON_THROW_ON_ERROR);
        $detalles = $this->db->table('detalles_plan dp')->select('dp.*,pr.codigo,pr.nombre,pr.unidad,pv.razon_social,pv.identificacion_fiscal,dc.precio_unitario,dc.costo_adicional_unitario,dc.plazo_dias,c.valida_hasta,c.origen')
            ->join('productos pr', 'pr.id = dp.producto_id')->join('detalle_cotizaciones dc', 'dc.id = dp.detalle_cotizacion_id', 'left')
            ->join('cotizaciones c', 'c.id = dc.cotizacion_id', 'left')->join('proveedores pv', 'pv.id = c.proveedor_id', 'left')
            ->where('dp.plan_id', $fila['plan_id'])->orderBy('dp.id')->get()->getResultArray();
        foreach ($detalles as &$detalle) {
            $detalle['cantidad_original'] = (int) ($originales[$detalle['producto_id']] ?? 0);
            $detalle['reserva_seguridad'] = (int) ($parametros['reservas_seguridad'][$detalle['producto_id']] ?? 0);
        }
        unset($detalle);
        return ['id' => (int) $fila['id'], 'solicitud_id' => $solicitudId, 'plan_id' => (int) $fila['plan_id'],
            'estado' => $fila['estado'], 'periodo' => $fila['periodo'], 'detalles' => $detalles,
            'total' => round(array_sum(array_column($detalles, 'costo_estimado')), 2)];
    }

    /** El controlador mantiene bloqueada la solicitud durante esta operación. */
    public function preparar(int $solicitudId, int $usuarioId, int $presupuestoId, array $cantidades, array $selecciones): int
    {
        $presupuesto = $this->db->table('presupuestos')->where('id', $presupuestoId)->get()->getRowArray();
        if ($presupuesto === null) {
            throw new InvalidArgumentException('Selecciona un presupuesto existente.');
        }
        $detalles = $this->detalles($solicitudId);
        $claves = array_map('strval', array_column($detalles, 'id'));
        if ($detalles === [] || count($detalles) > 8 || count($cantidades) !== count($detalles)
            || array_diff(array_map('strval', array_keys($cantidades)), $claves)
            || array_diff(array_map('strval', array_keys($selecciones)), $claves)) {
            throw new InvalidArgumentException('Revisa las cantidades y las ofertas de los productos de esta solicitud.');
        }
        $opciones = $this->opciones($detalles);
        $saldos = (new InventarioService())->saldos();
        $filas = [];
        $total = 0;
        foreach ($detalles as $detalle) {
            $valor = $cantidades[$detalle['id']] ?? null;
            $cantidad = is_scalar($valor) ? filter_var($valor, FILTER_VALIDATE_INT) : false;
            if (! $detalle['producto_activo'] || $cantidad === false || $cantidad < 1 || $cantidad > 999999) {
                throw new InvalidArgumentException('Cada producto debe estar activo y tener una cantidad entre 1 y 999999.');
            }
            $stock = (int) ($saldos[$detalle['producto_id']] ?? 0);
            $necesidad = PlanificacionService::necesidad($cantidad, (int) $detalle['stock_seguridad'], $stock, 0);
            $elegida = null;
            if ($necesidad > 0) {
                $valor = $selecciones[$detalle['id']] ?? null;
                $ofertaId = is_scalar($valor) ? filter_var($valor, FILTER_VALIDATE_INT) : false;
                foreach ($opciones[$detalle['producto_id']] ?? [] as $oferta) {
                    if ((int) $oferta['id'] === $ofertaId && (int) $oferta['cantidad_disponible'] >= $necesidad) {
                        $elegida = $oferta;
                        break;
                    }
                }
                if ($elegida === null) {
                    throw new InvalidArgumentException('Selecciona una oferta vigente con disponibilidad suficiente para ' . $detalle['nombre'] . '.');
                }
            }
            $costo = $elegida === null ? 0 : PlanificacionService::costo($necesidad, (float) $elegida['precio_unitario'], (float) $elegida['costo_adicional_unitario']);
            $total += $costo;
            if (! is_finite($total) || $total > 9999999999.99) {
                throw new InvalidArgumentException('El importe de la cotización supera el máximo admitido.');
            }
            $filas[] = ['producto_id' => $detalle['producto_id'], 'detalle_cotizacion_id' => $elegida['id'] ?? null,
                'consumo_estimado' => $cantidad, 'stock_corte' => $stock, 'pendiente_a_tiempo' => 0,
                'necesidad' => $necesidad, 'cantidad_sugerida' => $necesidad, 'costo_estimado' => $costo,
                'fecha_necesidad' => date('Y-m-d'), 'prioridad_snapshot' => $detalle['prioridad'],
                'motivo' => $necesidad === 0 ? 'Demanda cubierta por existencias y reserva de seguridad.' : 'Compra para la demanda revisada del departamento y su reserva de seguridad.'];
        }
        $vinculo = $this->db->table('cotizaciones_solicitud')->where('solicitud_id', $solicitudId)->get()->getRowArray();
        $datos = ['presupuesto_id' => $presupuestoId, 'usuario_id' => $usuarioId, 'fecha_corte' => date('Y-m-d'),
            'fecha_generacion' => date('Y-m-d H:i:s'), 'estado' => 'BORRADOR', 'version_metodo' => 'SOLICITUD-STOCK-v1',
            'parametros_json' => json_encode(['solicitud_id' => $solicitudId, 'origen_demanda' => 'SOLICITUD',
                'reservas_seguridad' => array_column($detalles, 'stock_seguridad', 'producto_id'),
                'cantidades_originales' => array_column($detalles, 'cantidad', 'producto_id')], JSON_THROW_ON_ERROR)];
        if ($vinculo !== null) {
            $tabla = $this->db->escapeIdentifiers($this->db->prefixTable('planes_compra'));
            $bloqueo = $this->db->getPlatform() === 'Postgre' ? ' FOR UPDATE' : '';
            $plan = $this->db->query("SELECT * FROM {$tabla} WHERE id = ?" . $bloqueo, [$vinculo['plan_id']])->getRowArray();
            if ($plan === null || $plan['estado'] !== 'BORRADOR' || $vinculo['resultado_json'] !== null) {
                throw new InvalidArgumentException('Solo se puede modificar una cotización que siga como borrador.');
            }
            $planId = (int) $plan['id'];
            $this->db->table('planes_compra')->where('id', $planId)->update($datos);
            $this->db->table('detalles_plan')->where('plan_id', $planId)->delete();
        } else {
            $this->db->table('planes_compra')->insert($datos);
            $planId = (int) $this->db->insertID();
            $this->db->table('cotizaciones_solicitud')->insert(['solicitud_id' => $solicitudId, 'plan_id' => $planId]);
        }
        foreach ($filas as $fila) {
            $this->db->table('detalles_plan')->insert(['plan_id' => $planId] + $fila);
        }
        return $planId;
    }
}
