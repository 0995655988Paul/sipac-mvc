<?php

namespace App\Datos;

use CodeIgniter\Model;

class UsuarioModel extends Model
{
    protected $table = 'usuarios';
    protected $primaryKey = 'id';
    protected $allowedFields = ['nombre', 'correo', 'clave_hash', 'rol', 'activo'];
    protected $returnType = 'array';
    protected array $casts = ['activo' => 'boolean'];
}
