<?php

namespace App\Acciones;

use App\Datos\UsuarioModel;
use App\Calculos\ActividadService;
use App\Seguridad\Permisos;
use CodeIgniter\Exceptions\PageNotFoundException;

class Home extends BaseController
{
    public function index()
    {
        if (session()->has('usuario_id')) {
            return redirect()->to(site_url('panel'));
        }
        return view('login');
    }

    public function registro()
    {
        if (! config('App')->registroHabilitado) {
            throw PageNotFoundException::forPageNotFound();
        }
        if (session()->has('usuario_id')) {
            return redirect()->to(site_url('panel'));
        }
        return view('registro', ['datos' => [], 'errores' => []]);
    }

    public function registrar()
    {
        if (! config('App')->registroHabilitado) {
            throw PageNotFoundException::forPageNotFound();
        }
        $datos = ['nombre' => trim($this->texto('nombre')), 'correo' => strtolower(trim($this->texto('correo')))];
        $password = $this->texto('password');
        $confirmacion = $this->texto('confirmar_password');
        $this->validateData($datos + ['password' => $password, 'confirmar_password' => $confirmacion], [
            'nombre' => 'required|min_length[3]|max_length[120]',
            'correo' => 'required|max_length[254]|valid_email|is_unique[usuarios.correo]',
            'password' => 'required|min_length[8]|max_length[72]',
            'confirmar_password' => 'required|matches[password]',
        ]);
        $errores = $this->validator->getErrors();
        if ($errores === [] && ! preg_match('/(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^a-zA-Z0-9\s])/u', $password)) {
            $errores['password'] = 'La contraseña debe incluir mayúscula, minúscula, número y símbolo.';
        }
        if ($errores !== []) {
            $this->response->setStatusCode(422);
            return view('registro', ['datos' => $datos, 'errores' => $errores]);
        }
        $creado = (new UsuarioModel())->insert($datos + ['clave_hash' => password_hash($password, PASSWORD_BCRYPT), 'rol' => 'USUARIO', 'activo' => true]);
        if ($creado === false) {
            $this->response->setStatusCode(500);
            return view('registro', ['datos' => $datos, 'errores' => ['registro' => 'No se pudo crear la cuenta.']]);
        }
        return redirect()->to(site_url('/'))->with('exito', 'Cuenta creada. Ya puedes iniciar sesión.');
    }

    public function autenticar()
    {
        $correo = strtolower(trim($this->texto('correo')));
        $password = $this->texto('password');
        $registro = null;
        if (strlen($correo) <= 254 && strlen($password) <= 72) {
            $registro = (new UsuarioModel())->where('correo', $correo)->where('activo', true)->first();
        }
        if ($registro === null || ! in_array($registro['rol'], Permisos::ROLES, true) || ! password_verify($password, $registro['clave_hash'])) {
            return redirect()->to(site_url('/'))->with('error', 'Correo o contraseña incorrectos.');
        }
        session()->regenerate(true);
        session()->set(['usuario_id' => $registro['id'], 'usuario' => $registro['nombre'], 'rol' => $registro['rol'],
            'version_acceso' => hash('sha256', $registro['clave_hash'])]);
        ActividadService::registrar('Inició sesión');
        return redirect()->to(site_url('panel'));
    }

    public function salir()
    {
        ActividadService::registrar('Cerró sesión');
        session()->destroy();
        return redirect()->to(site_url('/'));
    }

    private function texto(string $campo): string
    {
        $valor = $this->request->getPost($campo);
        return is_string($valor) ? $valor : '';
    }
}
