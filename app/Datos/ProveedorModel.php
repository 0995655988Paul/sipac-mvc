<?php

namespace App\Datos;

use CodeIgniter\Model;

class ProveedorModel extends Model
{
    protected $table = 'proveedores';
    protected $primaryKey = 'id';
    protected $allowedFields = ['razon_social', 'identificacion_fiscal', 'contacto', 'correo', 'telefono', 'activo'];
    protected $returnType = 'array';
    protected array $casts = ['activo' => 'boolean'];
}
