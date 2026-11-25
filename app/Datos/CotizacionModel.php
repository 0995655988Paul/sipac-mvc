<?php

namespace App\Datos;

use CodeIgniter\Model;

class CotizacionModel extends Model
{
    protected $table = 'cotizaciones';
    protected $primaryKey = 'id';
    protected $allowedFields = ['proveedor_id', 'fecha_emision', 'valida_hasta', 'estado', 'origen'];
    protected $returnType = 'array';
}
