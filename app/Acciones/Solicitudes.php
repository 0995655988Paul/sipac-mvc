<?php

namespace App\Acciones;

use App\Calculos\ActividadService;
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
        $detalles = db_connect()->table('detalles_solicitud d')->select('d.*,p.codigo,p.nombre,p.unidad')
            ->join('productos p', 'p.id = d.producto_id')->where('d.solicitud_id', $id)->get()->getResultArray();
        return view('solicitudes/detalle', ['titulo' => 'Solicitud #' . $id, 'solicitud' => $solicitud, 'detalles' => $detalles]);
    }

    public function resolver(int $id)
    {
        $estado = $this->request->getPost('estado');
        $observacion = $this->request->getPost('observacion');
        $observacion = is_string($observacion) ? trim($observacion) : '';
        if (! in_array($estado, ['APROBADA', 'RECHAZADA'], true) || mb_strlen($observacion) > 1000
            || ($estado === 'RECHAZADA' && mb_strlen($observacion) < 10)) {
            return redirect()->to(site_url('solicitudes/' . $id))->with('error', 'Selecciona una resolución válida. Para rechazar, explica el motivo con al menos 10 caracteres.');
        }
        $db = db_connect();
        $db->transStart();
        $tabla = $db->escapeIdentifiers($db->prefixTable('solicitudes_materiales'));
        $bloqueo = $db->getPlatform() === 'Postgre' ? ' FOR UPDATE' : '';
        $solicitud = $db->query("SELECT * FROM {$tabla} WHERE id = ?" . $bloqueo, [$id])->getRowArray();
        if ($solicitud === null || $solicitud['estado'] !== 'PENDIENTE') {
            $db->transRollback();
            return redirect()->to(site_url('solicitudes'))->with('error', 'Solo se pueden resolver solicitudes pendientes.');
        }
        $db->table('solicitudes_materiales')->where('id', $id)->update(['estado' => $estado,
            'observacion' => $observacion, 'resuelto_por' => (int) session('usuario_id'), 'fecha_resolucion' => date('Y-m-d H:i:s')]);
        ActividadService::registrar($estado === 'APROBADA' ? 'Aprobó una solicitud de materiales' : 'Rechazó una solicitud de materiales', 'Solicitud #' . $id);
        $db->transComplete();
        if (! $db->transStatus()) {
            throw new \RuntimeException('No se pudo resolver la solicitud.');
        }
        return redirect()->to(site_url('solicitudes/' . $id))->with('exito', 'Solicitud ' . strtolower($estado) . '.');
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
