<?php

namespace App\Acciones;

use App\Calculos\ActividadService;
use App\Calculos\CotizacionSolicitudService;
use App\Calculos\InventarioService;
use App\Datos\ProductoModel;
use App\Seguridad\Permisos;
use CodeIgniter\Exceptions\PageNotFoundException;

class Solicitudes extends BaseController
{
    public function index()
    {
        $consulta = db_connect()->table('solicitudes_materiales s')->select('s.*,u.nombre AS departamento')
            ->join('usuarios u', 'u.id = s.usuario_id');
        if (! Permisos::esAdministrador()) {
            $consulta->where('s.usuario_id', (int) session('usuario_id'));
        }
        return view('solicitudes/index', ['titulo' => 'Solicitudes de materiales', 'solicitudes' => $consulta->orderBy('s.id', 'DESC')->get()->getResultArray()]);
    }

    public function nuevo()
    {
        return $this->formulario(['justificacion' => '', 'filas' => [['producto_id' => '', 'cantidad' => 1]]]);
    }

    public function guardar()
    {
        $justificacion = $this->request->getPost('justificacion');
        $justificacion = is_string($justificacion) ? trim($justificacion) : '';
        $productos = $this->request->getPost('producto_id');
        $cantidades = $this->request->getPost('cantidad');
        $productos = is_array($productos) ? $productos : [];
        $cantidades = is_array($cantidades) ? $cantidades : [];
        $errores = [];
        if (mb_strlen($justificacion) < 10 || mb_strlen($justificacion) > 1000) {
            $errores[] = 'Explica la necesidad usando entre 10 y 1000 caracteres.';
        }
        if (count($productos) < 1 || count($productos) > 8) {
            $errores[] = 'Incluye entre 1 y 8 productos.';
        }
        $filas = [];
        $vistos = [];
        foreach (array_slice($productos, 0, 8) as $indice => $producto) {
            $productoId = is_scalar($producto) ? filter_var($producto, FILTER_VALIDATE_INT) : false;
            $valor = $cantidades[$indice] ?? null;
            $cantidad = is_scalar($valor) ? filter_var($valor, FILTER_VALIDATE_INT) : false;
            $filas[] = ['producto_id' => $productoId ?: '', 'cantidad' => $cantidad ?: ''];
            if (! $productoId || (new ProductoModel())->where('id', $productoId)->where('activo', true)->first() === null) {
                $errores[] = 'Selecciona productos existentes y activos.';
            }
            if (isset($vistos[$productoId ?: 0])) {
                $errores[] = 'No repitas un producto en la misma solicitud.';
            }
            $vistos[$productoId ?: 0] = true;
            if ($cantidad === false || $cantidad < 1 || $cantidad > 999999) {
                $errores[] = 'Cada cantidad debe ser un entero entre 1 y 999999.';
            }
        }
        if ($errores !== []) {
            $this->response->setStatusCode(422);
            return $this->formulario(['justificacion' => $justificacion, 'filas' => $filas], array_unique($errores));
        }
        $db = db_connect();
        $db->transStart();
        // La cuenta solicitante se obtiene de la sesión, nunca del formulario.
        $db->table('solicitudes_materiales')->insert(['usuario_id' => (int) session('usuario_id'),
            'fecha' => date('Y-m-d H:i:s'), 'estado' => 'PENDIENTE', 'justificacion' => $justificacion]);
        $id = (int) $db->insertID();
        foreach ($filas as $fila) {
            $db->table('detalles_solicitud')->insert(['solicitud_id' => $id] + $fila);
        }
        ActividadService::registrar('Envió una solicitud de materiales', 'Solicitud #' . $id);
        $db->transComplete();
        if (! $db->transStatus()) {
            throw new \RuntimeException('No se pudo guardar la solicitud.');
        }
        return redirect()->to(site_url('solicitudes/' . $id))->with('exito', 'Solicitud enviada al administrador.');
    }

    public function detalle(int $id)
    {
        $solicitud = $this->buscar($id);
        $servicio = new CotizacionSolicitudService();
        return view('solicitudes/detalle', ['titulo' => 'Solicitud #' . $id, 'solicitud' => $solicitud,
            'detalles' => $servicio->detalles($id), 'cotizacion' => $servicio->paraSolicitud($id)]);
    }

    public function cotizar(int $id)
    {
        $solicitud = $this->buscar($id);
        if ($solicitud['estado'] !== 'PENDIENTE') {
            return redirect()->to(site_url('solicitudes/' . $id))->with('error', 'Solo se pueden cotizar solicitudes pendientes.');
        }
        return $this->formularioCotizacion($solicitud);
    }

    public function prepararPlan(int $id)
    {
        $solicitud = $this->buscar($id);
        $cantidades = $this->request->getPost('cantidades');
        $selecciones = $this->request->getPost('selecciones');
        $datos = ['presupuesto_id' => $this->request->getPost('presupuesto_id'),
            'cantidades' => is_array($cantidades) ? $cantidades : [], 'selecciones' => is_array($selecciones) ? $selecciones : []];
        $db = db_connect();
        $db->transBegin();
        try {
            $tabla = $db->escapeIdentifiers($db->prefixTable('solicitudes_materiales'));
            $bloqueo = $db->getPlatform() === 'Postgre' ? ' FOR UPDATE' : '';
            $actual = $db->query("SELECT * FROM {$tabla} WHERE id = ?" . $bloqueo, [$id])->getRowArray();
            if ($actual === null || $actual['estado'] !== 'PENDIENTE') {
                throw new \InvalidArgumentException('La solicitud ya fue resuelta y no puede modificarse.');
            }
            $valor = $datos['presupuesto_id'];
            $presupuestoId = is_scalar($valor) ? (int) filter_var($valor, FILTER_VALIDATE_INT) : 0;
            $planId = (new CotizacionSolicitudService($db))->preparar($id, (int) session('usuario_id'), $presupuestoId, $datos['cantidades'], $datos['selecciones']);
            ActividadService::registrar('Preparó o modificó la cotización de una solicitud', 'Solicitud #' . $id . ' · Plan #' . $planId);
            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new \RuntimeException('No se pudo guardar la cotización completa.');
            }
        } catch (\InvalidArgumentException $error) {
            $db->transRollback();
            $this->response->setStatusCode(422);
            return $this->formularioCotizacion($solicitud, $datos, [$error->getMessage()]);
        } catch (\Throwable $error) {
            $db->transRollback();
            throw $error;
        }
        return redirect()->to(site_url('planificacion/' . $planId))->with('exito', 'Cotización guardada como borrador. Revisa el impacto presupuestario antes de aprobar.');
    }

    public function resolver(int $id)
    {
        $estado = $this->request->getPost('estado');
        $observacion = $this->request->getPost('observacion');
        $observacion = is_string($observacion) ? trim($observacion) : '';
        if ($estado === 'APROBADA') {
            return redirect()->to(site_url('solicitudes/' . $id . '/cotizar'))->with('error', 'Prepara y revisa el plan para aprobar la solicitud con proveedores y presupuesto.');
        }
        if ($estado !== 'RECHAZADA' || mb_strlen($observacion) > 1000 || mb_strlen($observacion) < 10) {
            return redirect()->to(site_url('solicitudes/' . $id))->with('error', 'Para rechazar, explica el motivo usando entre 10 y 1000 caracteres.');
        }
        $db = db_connect();
        $db->transBegin();
        try {
            $tabla = $db->escapeIdentifiers($db->prefixTable('solicitudes_materiales'));
            $bloqueo = $db->getPlatform() === 'Postgre' ? ' FOR UPDATE' : '';
            $solicitud = $db->query("SELECT * FROM {$tabla} WHERE id = ?" . $bloqueo, [$id])->getRowArray();
            if ($solicitud === null || $solicitud['estado'] !== 'PENDIENTE') {
                $db->transRollback();
                return redirect()->to(site_url('solicitudes'))->with('error', 'Solo se pueden resolver solicitudes pendientes.');
            }
            $vinculo = $db->table('cotizaciones_solicitud')->where('solicitud_id', $id)->get()->getRowArray();
            if ($vinculo !== null) {
                $tablaPlan = $db->escapeIdentifiers($db->prefixTable('planes_compra'));
                $plan = $db->query("SELECT * FROM {$tablaPlan} WHERE id = ?" . $bloqueo, [$vinculo['plan_id']])->getRowArray();
                if ($plan === null || $plan['estado'] !== 'BORRADOR') {
                    throw new \RuntimeException('El estado del plan no permite rechazar esta solicitud.');
                }
                $db->table('planes_compra')->where('id', $plan['id'])->update(['estado' => 'RECHAZADO']);
            }
            $db->table('solicitudes_materiales')->where('id', $id)->update(['estado' => $estado,
                'observacion' => $observacion, 'resuelto_por' => (int) session('usuario_id'), 'fecha_resolucion' => date('Y-m-d H:i:s')]);
            ActividadService::registrar('Rechazó una solicitud de materiales', 'Solicitud #' . $id);
            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new \RuntimeException('No se pudo resolver la solicitud.');
            }
        } catch (\Throwable $error) {
            $db->transRollback();
            throw $error;
        }
        return redirect()->to(site_url('solicitudes/' . $id))->with('exito', 'Solicitud ' . strtolower($estado) . '.');
    }

    private function formularioCotizacion(array $solicitud, ?array $datos = null, array $errores = []): string
    {
        $servicio = new CotizacionSolicitudService();
        $detalles = $servicio->detalles((int) $solicitud['id']);
        $cotizacion = $servicio->paraSolicitud((int) $solicitud['id']);
        if ($datos === null) {
            $datos = ['presupuesto_id' => '', 'cantidades' => [], 'selecciones' => []];
            $previos = array_column($cotizacion['detalles'] ?? [], null, 'producto_id');
            foreach ($detalles as $detalle) {
                $previo = $previos[$detalle['producto_id']] ?? [];
                $datos['cantidades'][$detalle['id']] = $previo['consumo_estimado'] ?? $detalle['cantidad'];
                $datos['selecciones'][$detalle['id']] = $previo['detalle_cotizacion_id'] ?? '';
            }
            if ($cotizacion !== null) {
                $datos['presupuesto_id'] = db_connect()->table('planes_compra')->where('id', $cotizacion['plan_id'])->get()->getRow('presupuesto_id');
            }
        }
        return view('solicitudes/cotizar', ['titulo' => 'Cotizar solicitud #' . $solicitud['id'], 'solicitud' => $solicitud,
            'detalles' => $detalles, 'cotizacion' => $cotizacion, 'opciones' => $servicio->opciones($detalles),
            'saldos' => (new InventarioService())->saldos(), 'datos' => $datos, 'errores' => $errores,
            'presupuestos' => db_connect()->table('presupuestos')->orderBy('periodo', 'DESC')->get()->getResultArray()]);
    }

    private function buscar(int $id): array
    {
        $consulta = db_connect()->table('solicitudes_materiales s')->select('s.*,u.nombre AS departamento,a.nombre AS administrador')
            ->join('usuarios u', 'u.id = s.usuario_id')->join('usuarios a', 'a.id = s.resuelto_por', 'left')->where('s.id', $id);
        if (! Permisos::esAdministrador()) {
            $consulta->where('s.usuario_id', (int) session('usuario_id'));
        }
        $solicitud = $consulta->get()->getRowArray();
        if ($solicitud === null) {
            throw PageNotFoundException::forPageNotFound('Solicitud no encontrada.');
        }
        return $solicitud;
    }

    private function formulario(array $datos, array $errores = []): string
    {
        if ($datos['filas'] === []) {
            $datos['filas'] = [['producto_id' => '', 'cantidad' => 1]];
        }
        return view('solicitudes/formulario', ['titulo' => 'Solicitar materiales', 'datos' => $datos, 'errores' => $errores,
            'productos' => (new ProductoModel())->where('activo', true)->orderBy('nombre')->findAll()]);
    }
}
