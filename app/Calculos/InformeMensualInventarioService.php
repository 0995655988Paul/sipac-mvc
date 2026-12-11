<?php

namespace App\Calculos;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use InvalidArgumentException;

final class InformeMensualInventarioService
{
    private BaseConnection $db;
    private const MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
        'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function generar(string $mes): array
    {
        if (! preg_match('/\A(\d{4})-(0[1-9]|1[0-2])\z/', $mes, $partes) || (int) $partes[1] < 1900) {
            throw new InvalidArgumentException('Selecciona un mes válido a partir de enero de 1900.');
        }
        $inicio = new DateTimeImmutable($mes . '-01');
        $fin = $inicio->format('Y-m-t');
        $total = $this->db->table('ordenes_compra')->selectSum('total')
            ->where('fecha_emision >=', $inicio->format('Y-m-d'))->where('fecha_emision <=', $fin)
            ->where('estado !=', 'CANCELADA')->get()->getRow('total');
        $consumos = $this->db->table('movimientos_inventario m')
            ->select('p.id AS producto_id,p.nombre,p.unidad,SUM(m.cantidad) AS cantidad')
            ->join('productos p', 'p.id = m.producto_id')->where('m.tipo', 'consumo')
            ->where('m.fecha >=', $inicio->format('Y-m-d'))->where('m.fecha <=', $fin)
            ->groupBy('p.id,p.nombre,p.unidad')->orderBy('p.nombre')->orderBy('p.id')->get()->getResultArray();
        return ['mes' => $mes, 'etiqueta' => self::MESES[(int) $partes[2]] . ' de ' . $partes[1],
            'total_mes' => round((float) $total, 2), 'consumos' => $consumos];
    }
}
