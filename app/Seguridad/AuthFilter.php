<?php

namespace App\Seguridad;

use App\Datos\UsuarioModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    // Comprueba la sesión antes del CRUD.
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! session()->has('usuario_id')) {
            return redirect()->to(site_url('/'))
                ->with('error', 'Inicia sesión para acceder a SIPAC.');
        }
        // Relee la cuenta para aplicar cambios de rol o desactivaciones a sesiones abiertas.
        $usuario = (new UsuarioModel())->find((int) session('usuario_id'));
        if ($usuario === null || ! $usuario['activo'] || ! in_array($usuario['rol'], Permisos::ROLES, true)
            || (session()->has('version_acceso') && ! hash_equals(hash('sha256', $usuario['clave_hash']), (string) session('version_acceso')))) {
            session()->remove(['usuario_id', 'usuario', 'rol', 'version_acceso']);
            return redirect()->to(site_url('/'))->with('error', 'Tu cuenta ya no tiene acceso. Contacta al administrador.');
        }
        session()->set(['usuario_id' => $usuario['id'], 'usuario' => $usuario['nombre'], 'rol' => $usuario['rol'],
            'version_acceso' => hash('sha256', $usuario['clave_hash'])]);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->setHeader('Cache-Control', 'no-store');
    }
}
