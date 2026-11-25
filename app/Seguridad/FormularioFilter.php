<?php

namespace App\Seguridad;

use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Conserva la verificación CSRF y evita reutilizar formularios desde la caché. */
class FormularioFilter extends CSRF
{
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->setHeader('Cache-Control', 'no-store, max-age=0');
    }
}
