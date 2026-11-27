<?php

namespace App\Seguridad;

use App\Calculos\ActividadService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class ActividadFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if ($request->getMethod() !== 'GET' || $response->getStatusCode() !== 200 || ! session()->has('usuario_id')) {
            return;
        }
        $modulos = [
            'Admin' => 'el resumen', 'Productos' => 'productos', 'Inventario' => 'inventario',
            'Proveedores' => 'proveedores', 'Cotizaciones' => 'cotizaciones', 'Presupuestos' => 'presupuestos',
            'Planificacion' => 'planificación', 'Solicitudes' => 'solicitudes de materiales',
            'Usuarios' => 'cuentas y actividad', 'Api' => 'ofertas de un producto',
        ];
        $clase = basename(str_replace('\\', '/', service('router')->controllerName()));
        if (isset($modulos[$clase])) {
            ActividadService::registrar('Consultó ' . $modulos[$clase], $request->getUri()->getPath());
        }
    }
}
