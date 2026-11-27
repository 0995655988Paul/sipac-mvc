<?php

namespace App\Seguridad;

use App\Calculos\ActividadService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AdminFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! Permisos::esAdministrador()) {
            ActividadService::registrar('Intentó acceder a una función de administrador', $request->getUri()->getPath());
            $response = service('response')->setStatusCode(403);
            if (str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return $response->setJSON(['error' => 'Esta acción requiere una cuenta administradora.']);
            }
            return $response->setBody(view('sin_permiso', ['titulo' => 'Acceso restringido']));
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->setHeader('Cache-Control', 'no-store');
    }
}
