<?php

namespace App\Seguridad;

class Permisos
{
    public const ROLES = ['ADMIN', 'USUARIO'];

    public static function esAdministrador(): bool
    {
        return session()->has('usuario_id') && session('rol') === 'ADMIN';
    }
}
