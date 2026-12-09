<?php

namespace App\Acciones;

use App\Datos\DetallePlanModel;
use App\Datos\PlanCompraModel;
use App\Datos\PresupuestoModel;
use App\Datos\ProductoModel;
use App\Calculos\InventarioService;
use App\Calculos\PlanificacionService;
use App\Calculos\PronosticoService;
use App\Calculos\ActividadService;
use App\Calculos\InformePresupuestarioService;
use App\Calculos\CotizacionSolicitudService;
use CodeIgniter\Exceptions\PageNotFoundException;

class Planificacion extends BaseController
{
    public function index()
    {
        $planes = db_connect()->table('planes_compra p')->select('p.*,b.periodo,b.monto_autorizado,u.nombre AS creador,COUNT(dp.id) AS productos,SUM(dp.costo_estimado) AS total_estimado')
            ->join('presupuestos b', 'b.id = p.presupuesto_id')->join('usuarios u', 'u.id = p.usuario_id')->join('detalles_plan dp', 'dp.plan_id = p.id', 'left')
            ->groupBy('p.id,b.periodo,b.monto_autorizado,u.nombre')->orderBy('p.id', 'DESC')->get()->getResultArray();
        return view('planificacion/index', ['titulo' => 'Planificación de compras', 'planes' => $planes]);
    }

    public function nuevo()
    {
        return view('planificacion/formulario', [
            'titulo' => 'Generar plan de compra',
            'presupuestos' => (new PresupuestoModel())->orderBy('periodo', 'DESC')->findAll(),
            'productos' => (new ProductoModel())->where('activo', true)->orderBy('nombre')->findAll(),
            'saldos' => (new InventarioService())->saldos(),
            'errores' => [],
            'datos' => ['presupuesto_id' => '', 'fecha_corte' => date('Y-m-d'), 'productos' => [['producto_id' => '', 'historial' => '80, 90, 100']]],
        ]);
    }

    public function guardar()
    {
        $presupuestoId = (int) $this->request->getPost('presupuesto_id');
        $fechaCorte = trim((string) $this->request->getPost('fecha_corte'));
        $productoIds = $this->request->getPost('producto_id');
        $historiales = $this->request->getPost('historial');
        $detallesCotizacion = $this->request->getPost('detalle_cotizacion_id');
        $productoIds = is_array($productoIds) ? $productoIds : [];
        $historiales = is_array($historiales) ? $historiales : [];
        $detallesCotizacion = is_array($detallesCotizacion) ? $detallesCotizacion : [];
        $datos = ['presupuesto_id' => $presupuestoId, 'fecha_corte' => $fechaCorte, 'productos' => []];
        foreach ($productoIds as $indice => $productoId) {
            $datos['productos'][] = ['producto_id' => (int) $productoId, 'historial' => (string) ($historiales[$indice] ?? ''), 'detalle_cotizacion_id' => (int) ($detallesCotizacion[$indice] ?? 0)];
        }
        $errores = [];
        if ((new PresupuestoModel())->find($presupuestoId) === null) {
            $errores['presupuesto_id'] = 'Selecciona un presupuesto existente.';
        }
        if (! $this->fechaValida($fechaCorte) || $fechaCorte > date('Y-m-d')) {
            $errores['fecha_corte'] = 'La fecha de corte debe ser válida y no posterior a hoy.';
        }
        if (count($productoIds) < 1 || count($productoIds) > 8) {
            $errores['productos'] = 'Un plan debe incluir entre 1 y 8 productos.';
        }

        $vistos = [];
        $saldos = (new InventarioService())->saldos();
        $productos = new ProductoModel();
        $detalles = [];
        foreach ($productoIds as $indice => $productoId) {
            $productoId = (int) $productoId;
            if (isset($vistos[$productoId])) {
                $errores['productos'] = 'No repitas el mismo producto dentro del plan.';
                continue;
            }
            $vistos[$productoId] = true;
            $producto = $productos->where('id', $productoId)->where('activo', true)->first();
            if ($producto === null) {
                $errores['producto_' . $indice] = 'El producto seleccionado no existe o está inactivo.';
                continue;
            }
            $historial = $this->parsearHistorial((string) ($historiales[$indice] ?? ''));
            if (count($historial) < 3 || count($historial) > 6) {
                $errores['historial_' . $indice] = 'Registra de 3 a 6 consumos mensuales cerrados, separados por coma.';
                continue;
            }
            $consumo = PronosticoService::suavizar($historial);
            $stock = (int) ($saldos[$productoId] ?? 0);
            $detalleCotizacionId = (int) ($detallesCotizacion[$indice] ?? 0);
            $cotizacion = $detalleCotizacionId > 0 ? $this->cotizacionValida($detalleCotizacionId, $productoId) : null;
            if ($detalleCotizacionId > 0 && $cotizacion === null) {
                $errores['detalle_cotizacion_' . $indice] = 'La cotización no corresponde al producto o ya no está vigente.';
            }
            $necesidad = PlanificacionService::necesidad($consumo, (int) $producto['stock_seguridad'], $stock, 0);
            $cantidad = $cotizacion === null ? 0 : min($necesidad, (int) $cotizacion['cantidad_disponible']);
            $costo = $cotizacion === null ? 0 : PlanificacionService::costo($cantidad, (float) $cotizacion['precio_unitario'], (float) $cotizacion['costo_adicional_unitario']);
            $detalles[] = ['producto' => $producto, 'detalle_cotizacion_id' => $cotizacion['id'] ?? null, 'consumo' => $consumo, 'stock' => $stock, 'necesidad' => $necesidad, 'cantidad' => $cantidad, 'costo' => $costo, 'cotizacion' => $cotizacion, 'fecha_necesidad' => date('Y-m-d', strtotime('first day of next month')), 'motivo' => PlanificacionService::motivo($necesidad, $cantidad, $cotizacion), 'historial' => $historial];
        }

        if ($errores !== []) {
            $this->response->setStatusCode(422);
            return $this->formularioConDatos($datos, $errores);
        }

        $db = db_connect();
        $db->transStart();
        $plan = new PlanCompraModel();
        $plan->insert(['presupuesto_id' => $presupuestoId, 'usuario_id' => session('usuario_id'), 'fecha_corte' => $fechaCorte, 'fecha_generacion' => date('Y-m-d H:i:s'), 'estado' => 'BORRADOR', 'parametros_json' => json_encode(['alpha' => PronosticoService::ALPHA, 'historiales' => array_column($detalles, 'historial')], JSON_UNESCAPED_UNICODE), 'version_metodo' => 'SES-alpha-0.3-v1']);
        $planId = $db->insertID();
        $detalleModel = new DetallePlanModel();
        foreach ($detalles as $detalle) {
            $detalleModel->insert(['plan_id' => $planId, 'producto_id' => $detalle['producto']['id'], 'detalle_cotizacion_id' => $detalle['detalle_cotizacion_id'], 'consumo_estimado' => $detalle['consumo'], 'stock_corte' => $detalle['stock'], 'pendiente_a_tiempo' => 0, 'necesidad' => $detalle['necesidad'], 'cantidad_sugerida' => $detalle['cantidad'], 'costo_estimado' => $detalle['costo'], 'fecha_necesidad' => $detalle['fecha_necesidad'], 'prioridad_snapshot' => $detalle['producto']['prioridad'], 'motivo' => $detalle['motivo']]);
        }
        ActividadService::registrar('Generó un plan de compra', 'Plan #' . $planId);
        $db->transComplete();
        return redirect()->to(site_url('planificacion/' . $planId))->with('exito', 'Plan generado como borrador. Revísalo antes de aprobarlo.');
    }

    public function detalle(int $id)
    {
        $plan = db_connect()->table('planes_compra p')->select('p.*,b.periodo,b.monto_autorizado,u.nombre AS creador')->join('presupuestos b', 'b.id = p.presupuesto_id')->join('usuarios u', 'u.id = p.usuario_id')->where('p.id', $id)->get()->getRowArray();
        if ($plan === null) {
            throw PageNotFoundException::forPageNotFound('Plan no encontrado.');
        }
        $detalles = db_connect()->table('detalles_plan dp')->select('dp.*,pr.codigo,pr.nombre,pr.unidad,pv.razon_social,pv.identificacion_fiscal,dc.precio_unitario,dc.costo_adicional_unitario,dc.plazo_dias,c.origen AS origen_cotizacion')
            ->join('productos pr', 'pr.id = dp.producto_id')->join('detalle_cotizaciones dc', 'dc.id = dp.detalle_cotizacion_id', 'left')->join('cotizaciones c', 'c.id = dc.cotizacion_id', 'left')->join('proveedores pv', 'pv.id = c.proveedor_id', 'left')->where('dp.plan_id', $id)->get()->getResultArray();
        $total = array_sum(array_map(static fn (array $fila): float => (float) $fila['costo_estimado'], $detalles));
        $cotizacionSolicitud = $this->cotizacionSolicitud($id);
        if ($cotizacionSolicitud !== null && $plan['estado'] === 'APROBADO') {
            $detalles = $cotizacionSolicitud['detalles'];
            foreach ($detalles as &$detalle) {
                $detalle['origen_cotizacion'] = $detalle['origen'];
            }
            unset($detalle);
        }
        return view('planificacion/detalle', ['titulo' => 'Detalle del plan', 'plan' => $plan, 'detalles' => $detalles,
            'total' => $total, 'analisis' => $plan['estado'] === 'RECHAZADO' ? null : (new InformePresupuestarioService())->paraPlan($plan, $total),
            'cotizacionSolicitud' => $cotizacionSolicitud]);
    }

    public function aprobar(int $id)
    {
        $db = db_connect();
        $servicioSolicitud = new CotizacionSolicitudService($db);
        $vinculo = $servicioSolicitud->porPlan($id);
        $observacion = $this->request->getPost('observacion');
        $observacion = is_string($observacion) ? trim($observacion) : '';
        if (mb_strlen($observacion) > 1000) {
            return redirect()->to(site_url('planificacion/' . $id))->with('error', 'La observación admite hasta 1000 caracteres.');
        }
        $db->transBegin();
        try {
            // Se bloquean plan y presupuesto antes de calcular el saldo: dos aprobaciones
            // simultáneas no pueden utilizar el mismo dinero en PostgreSQL.
            $bloqueo = $db->getPlatform() === 'Postgre' ? ' FOR UPDATE' : '';
            // Preparar, modificar, rechazar y aprobar siguen el mismo orden de bloqueo.
            if ($vinculo !== null) {
                $tablaSolicitud = $db->escapeIdentifiers($db->prefixTable('solicitudes_materiales'));
                $solicitud = $db->query("SELECT * FROM {$tablaSolicitud} WHERE id = ?" . $bloqueo, [$vinculo['solicitud_id']])->getRowArray();
                if ($solicitud === null || $solicitud['estado'] !== 'PENDIENTE') {
                    $db->transRollback();
                    return redirect()->to(site_url('planificacion/' . $id))->with('error', 'La solicitud ya fue resuelta.');
                }
            }
            $tablaPlanes = $db->escapeIdentifiers($db->prefixTable('planes_compra'));
            $plan = $db->query("SELECT * FROM {$tablaPlanes} WHERE id = ?" . $bloqueo, [$id])->getRowArray();
            if ($plan === null || $plan['estado'] !== 'BORRADOR') {
                $db->transRollback();
                return redirect()->to(site_url('planificacion/' . $id))->with('error', 'Solo se puede aprobar un borrador existente.');
            }
            $tablaPresupuestos = $db->escapeIdentifiers($db->prefixTable('presupuestos'));
            $db->query("SELECT id FROM {$tablaPresupuestos} WHERE id = ?" . $bloqueo, [$plan['presupuesto_id']]);
            $idsOfertas = $db->table('detalles_plan')->select('detalle_cotizacion_id')->where('plan_id', $id)
                ->where('detalle_cotizacion_id !=', null)->get()->getResultArray();
            if ($bloqueo !== '' && $idsOfertas !== []) {
                $consulta = $db->table('detalle_cotizaciones dc')->select('dc.id')
                    ->join('cotizaciones c', 'c.id = dc.cotizacion_id')->join('proveedores pv', 'pv.id = c.proveedor_id')
                    ->join('productos pr', 'pr.id = dc.producto_id')
                    ->whereIn('dc.id', array_column($idsOfertas, 'detalle_cotizacion_id'))->orderBy('dc.id')->getCompiledSelect();
                $db->query($consulta . ' FOR UPDATE');
            }
            $detalles = $db->table('detalles_plan dp')->select('dp.*,dc.precio_unitario,dc.costo_adicional_unitario,dc.cantidad_disponible,dc.producto_id AS producto_oferta,dc.plazo_dias,c.proveedor_id,c.fecha_emision,c.valida_hasta,c.estado')
                ->select('CASE WHEN pv.activo THEN 1 ELSE 0 END AS proveedor_activo', false)
                ->select('CASE WHEN pr.activo THEN 1 ELSE 0 END AS producto_activo', false)
                ->join('detalle_cotizaciones dc', 'dc.id = dp.detalle_cotizacion_id', 'left')->join('cotizaciones c', 'c.id = dc.cotizacion_id', 'left')
                ->join('proveedores pv', 'pv.id = c.proveedor_id', 'left')->join('productos pr', 'pr.id = dp.producto_id')
                ->where('dp.plan_id', $id)->get()->getResultArray();
            $total = array_sum(array_map(static fn (array $fila): float => (float) $fila['costo_estimado'], $detalles));
            $analisis = (new InformePresupuestarioService($db))->paraPlan($plan, $total);
            if (! $analisis['puede_aprobar']) {
                $db->transRollback();
                return redirect()->to(site_url('planificacion/' . $id))->with('error', 'La aprobación fue rechazada: el plan supera el presupuesto disponible o no tiene presupuesto autorizado.');
            }
            foreach ($detalles as $detalle) {
                if (! $detalle['producto_activo'] || ((int) $detalle['necesidad'] > 0 && ((int) $detalle['cantidad_sugerida'] < 1
                    || $detalle['proveedor_id'] === null || ! $detalle['proveedor_activo'] || $detalle['fecha_emision'] > date('Y-m-d')
                    || $detalle['valida_hasta'] < date('Y-m-d') || $detalle['estado'] !== 'VIGENTE'
                    || (int) $detalle['producto_oferta'] !== (int) $detalle['producto_id']
                    || (int) $detalle['cantidad_disponible'] < (int) $detalle['cantidad_sugerida']))) {
                    $db->transRollback();
                    return redirect()->to(site_url('planificacion/' . $id))->with('error', 'La aprobación fue rechazada: existe una necesidad sin oferta vigente suficiente.');
                }
                if ((int) $detalle['cantidad_sugerida'] > 0 && abs(PlanificacionService::costo((int) $detalle['cantidad_sugerida'],
                    (float) $detalle['precio_unitario'], (float) $detalle['costo_adicional_unitario']) - (float) $detalle['costo_estimado']) > 0.005) {
                    $db->transRollback();
                    return redirect()->to(site_url('planificacion/' . $id))->with('error', 'El precio cambió. Modifica la cotización y revisa nuevamente el total antes de aprobar.');
                }
            }
            $grupos = [];
            foreach ($detalles as $detalle) {
                if ((int) $detalle['cantidad_sugerida'] > 0) {
                    $grupos[(int) $detalle['proveedor_id']][] = $detalle;
                }
            }
            foreach ($grupos as $proveedorId => $filas) {
                $fechaPrometida = date('Y-m-d');
                foreach ($filas as $fila) {
                    $prometida = date('Y-m-d', strtotime('+' . (int) $fila['plazo_dias'] . ' days'));
                    if ($prometida > $fechaPrometida) {
                        $fechaPrometida = $prometida;
                    }
                }
                $totalProveedor = array_sum(array_map(static fn (array $fila): float => (float) $fila['costo_estimado'], $filas));
                $db->table('ordenes_compra')->insert(['proveedor_id' => $proveedorId, 'presupuesto_id' => $plan['presupuesto_id'], 'plan_id' => $id, 'aprobado_por' => session('usuario_id'), 'fecha_emision' => date('Y-m-d'), 'fecha_prometida' => $fechaPrometida, 'estado' => 'EMITIDA', 'total' => $totalProveedor]);
                $ordenId = $db->insertID();
                foreach ($filas as $fila) {
                    $db->table('detalles_orden')->insert(['orden_id' => $ordenId, 'producto_id' => $fila['producto_id'], 'cantidad' => $fila['cantidad_sugerida'], 'precio_unitario' => $fila['precio_unitario'], 'costo_adicional_unitario' => $fila['costo_adicional_unitario']]);
                }
            }
            $analisis['tipo'] = 'APROBACION';
            $db->table('analisis_presupuestarios')->insert(['plan_id' => $id, 'usuario_id' => session('usuario_id'),
                'fecha' => $analisis['fecha_analisis'], 'version_metodo' => $analisis['version'],
                'resultado_json' => json_encode($analisis, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            $db->table('escenarios')->insert(['plan_id' => $id, 'nombre' => 'Base aprobada', 'variacion_consumo_pct' => 0, 'variacion_precio_pct' => 0, 'retraso_dias' => 0, 'costo_estimado' => $total, 'brecha' => 0, 'resultado_json' => json_encode(['estado' => 'APROBADO', 'total' => $total])]);
            $db->table('planes_compra')->where('id', $id)->update(['estado' => 'APROBADO']);
            if ($vinculo !== null) {
                $cotizacion = $servicioSolicitud->paraSolicitud((int) $vinculo['solicitud_id']);
                $cotizacion['fecha_aprobacion'] = date('Y-m-d H:i:s');
                $db->table('cotizaciones_solicitud')->where('id', $vinculo['id'])->update([
                    'resultado_json' => json_encode($cotizacion, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
                $db->table('solicitudes_materiales')->where('id', $vinculo['solicitud_id'])->update(['estado' => 'APROBADA',
                    'observacion' => $observacion, 'resuelto_por' => (int) session('usuario_id'), 'fecha_resolucion' => $cotizacion['fecha_aprobacion']]);
                ActividadService::registrar('Aprobó la solicitud y su cotización', 'Solicitud #' . $vinculo['solicitud_id'] . ' · Plan #' . $id);
            }
            ActividadService::registrar('Aprobó un plan de compra', 'Plan #' . $id);
            if (! $db->transStatus()) {
                throw new \RuntimeException('No se pudo registrar la aprobación completa del plan.');
            }
            if (! $db->transCommit()) {
                throw new \RuntimeException('No se pudo confirmar la aprobación del plan.');
            }
        } catch (\Throwable $error) {
            $db->transRollback();
            throw $error;
        }
        return redirect()->to(site_url('planificacion/' . $id))->with('exito', $grupos === [] ? 'Plan aprobado: las existencias cubren la demanda y no fue necesario emitir órdenes.' : 'Plan aprobado y órdenes de compra emitidas.');
    }

    private function cotizacionSolicitud(int $planId): ?array
    {
        $servicio = new CotizacionSolicitudService();
        $vinculo = $servicio->porPlan($planId);
        return $vinculo === null ? null : $servicio->paraSolicitud((int) $vinculo['solicitud_id']);
    }

    private function formularioConDatos(array $datos, array $errores): string
    {
        return view('planificacion/formulario', ['titulo' => 'Generar plan de compra', 'presupuestos' => (new PresupuestoModel())->orderBy('periodo', 'DESC')->findAll(), 'productos' => (new ProductoModel())->where('activo', true)->orderBy('nombre')->findAll(), 'saldos' => (new InventarioService())->saldos(), 'errores' => $errores, 'datos' => $datos]);
    }

    private function cotizacionValida(int $detalleId, int $productoId): ?array
    {
        return db_connect()->table('detalle_cotizaciones dc')->select('dc.*,c.proveedor_id,c.valida_hasta,c.estado')
            ->join('cotizaciones c', 'c.id = dc.cotizacion_id')->join('proveedores pv', 'pv.id = c.proveedor_id')
            ->where('dc.id', $detalleId)->where('dc.producto_id', $productoId)->where('pv.activo', true)
            ->where('c.estado', 'VIGENTE')->where('c.valida_hasta >=', date('Y-m-d'))->get()->getRowArray();
    }

    private function parsearHistorial(string $texto): array
    {
        $partes = preg_split('/[,;\s]+/', trim($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_filter(array_map(static fn (string $valor): int => (int) $valor, $partes), static fn (int $valor): bool => $valor >= 0));
    }

    private function fechaValida(string $fecha): bool
    {
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', $fecha);
        return $d !== false && $d->format('Y-m-d') === $fecha;
    }
}
