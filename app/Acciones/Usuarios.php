<?php

namespace App\Acciones;

use App\Calculos\ActividadService;
use App\Datos\UsuarioModel;
use App\Seguridad\Permisos;
use CodeIgniter\Exceptions\PageNotFoundException;

class Usuarios extends BaseController
{
    public function index()
    {
        return view('usuarios/index', ['titulo' => 'Cuentas de acceso', 'usuarios' => (new UsuarioModel())
            ->select('id,nombre,correo,rol,activo')->orderBy('nombre')->findAll()]);
    }

    public function nuevo()
    {
        return $this->formulario(['nombre' => '', 'correo' => '', 'rol' => 'USUARIO', 'activo' => true]);
    }

    public function guardar()
    {
        return $this->persistir(null);
    }

    public function editar(int $id)
    {
        return $this->formulario($this->buscar($id));
    }

    public function actualizar(int $id)
    {
        $this->buscar($id);
        return $this->persistir($id);
    }

    public function actividad(int $id)
    {
        $usuario = $this->buscar($id);
        $actividad = db_connect()->table('actividad_usuarios')->where('usuario_id', $id)
            ->orderBy('id', 'DESC')->limit(100)->get()->getResultArray();
        return view('usuarios/actividad', ['titulo' => 'Actividad de la cuenta', 'cuenta' => $usuario, 'actividad' => $actividad]);
    }

    private function persistir(?int $id)
    {
        $datos = ['nombre' => $this->texto('nombre'), 'correo' => strtolower($this->texto('correo')),
            'rol' => $this->texto('rol'), 'activo' => $this->request->getPost('activo') === '1'];
        $clave = $this->texto('password', false);
        $errores = [];
        if (mb_strlen($datos['nombre']) < 3 || mb_strlen($datos['nombre']) > 120) {
            $errores['nombre'] = 'Escribe entre 3 y 120 caracteres para el nombre del departamento o cuenta.';
        }
        if (strlen($datos['correo']) > 254 || ! filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
            $errores['correo'] = 'Escribe un correo válido.';
        }
        if (! in_array($datos['rol'], Permisos::ROLES, true)) {
            $errores['rol'] = 'Selecciona Departamento o Administrador.';
        }
        $modelo = new UsuarioModel();
        $consulta = $modelo->where('correo', $datos['correo']);
        if ($id !== null) {
            $consulta->where('id !=', $id);
        }
        if ($consulta->first() !== null) {
            $errores['correo'] = 'Ese correo ya pertenece a una cuenta.';
        }
        if ($id === null || $clave !== '') {
            if (strlen($clave) < 12 || strlen($clave) > 72 || str_contains($clave, "\0")
                || ! preg_match('/(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^a-zA-Z0-9\s])/u', $clave)) {
                $errores['password'] = 'Usa entre 12 y 72 caracteres, con mayúscula, minúscula, número y símbolo.';
            } elseif ($clave !== $this->texto('confirmar_password', false)) {
                $errores['password'] = 'Las contraseñas no coinciden.';
            }
        }
        if ($id === (int) session('usuario_id') && ($datos['rol'] !== 'ADMIN' || ! $datos['activo'])) {
            $errores['rol'] = 'Tu propia cuenta administradora debe conservar el rol y permanecer activa.';
        }
        if ($errores !== []) {
            $this->response->setStatusCode(422);
            return $this->formulario($datos + ($id === null ? [] : ['id' => $id]), $errores);
        }
        if ($clave !== '') {
            $datos['clave_hash'] = password_hash($clave, PASSWORD_BCRYPT);
        }
        $db = db_connect();
        $db->transStart();
        // Serializa los cambios de administradores en PostgreSQL para conservar acceso administrativo.
        if ($db->getPlatform() === 'Postgre') {
            $tabla = $db->escapeIdentifiers($db->prefixTable('usuarios'));
            $db->query("SELECT id FROM {$tabla} WHERE rol = 'ADMIN' AND activo = TRUE ORDER BY id FOR UPDATE");
        }
        $actor = (new UsuarioModel())->find((int) session('usuario_id'));
        if ($actor === null || ! $actor['activo'] || $actor['rol'] !== 'ADMIN') {
            $db->transRollback();
            return $this->response->setStatusCode(403)->setBody(view('sin_permiso', ['titulo' => 'Acceso restringido']));
        }
        if ($id === null) {
            $id = (int) (new UsuarioModel())->insert($datos);
            $accion = 'Creó una cuenta';
        } else {
            (new UsuarioModel())->update($id, $datos);
            $accion = 'Actualizó una cuenta';
        }
        ActividadService::registrar($accion, 'Cuenta #' . $id . ' · rol ' . $datos['rol'] . ' · ' . ($datos['activo'] ? 'activa' : 'inactiva'));
        $db->transComplete();
        if (! $db->transStatus() || $id < 1) {
            throw new \RuntimeException('No se pudo guardar la cuenta.');
        }
        return redirect()->to(site_url('usuarios'))->with('exito', 'Cuenta guardada. Sus permisos se aplican en la próxima petición.');
    }

    private function buscar(int $id): array
    {
        $cuenta = (new UsuarioModel())->select('id,nombre,correo,rol,activo')->find($id);
        if ($cuenta === null) {
            throw PageNotFoundException::forPageNotFound('Cuenta no encontrada.');
        }
        return $cuenta;
    }

    private function formulario(array $datos, array $errores = []): string
    {
        return view('usuarios/formulario', ['titulo' => isset($datos['id']) ? 'Editar cuenta' : 'Crear cuenta', 'datos' => $datos, 'errores' => $errores]);
    }

    private function texto(string $campo, bool $recortar = true): string
    {
        $valor = $this->request->getPost($campo);
        return is_string($valor) ? ($recortar ? trim($valor) : $valor) : '';
    }
}
