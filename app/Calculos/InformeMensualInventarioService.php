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
        $anio = (int) $partes[1];
        $inicio = new DateTimeImmutable($mes . '-01');
        $grupoMes = $this->db->getPlatform() === 'Postgre'
            ? "TO_CHAR(o.fecha_emision, 'YYYY-MM')" : "strftime('%Y-%m', o.fecha_emision)";
        // Sumar cabeceras evita multiplicar el importe de órdenes con varios productos.
        $compras = $this->db->table('ordenes_compra o')
            ->select($grupoMes . ' AS mes, COUNT(*) AS ordenes, SUM(o.total) AS total', false)
            ->where('o.fecha_emision >=', $anio . '-01-01')->where('o.fecha_emision <=', $anio . '-12-31')
            ->where('o.estado !=', 'CANCELADA')->groupBy($grupoMes, false)->get()->getResultArray();
        $porMes = array_column($compras, null, 'mes');
        $mensuales = [];
        $totalAnual = 0;
        $ordenesAnuales = 0;
        for ($numero = 1; $numero <= 12; $numero++) {
            $periodo = sprintf('%04d-%02d', $anio, $numero);
            $fila = $porMes[$periodo] ?? [];
            $centavos = (int) round((float) ($fila['total'] ?? 0) * 100);
            $ordenes = (int) ($fila['ordenes'] ?? 0);
            $mensuales[] = ['mes' => $periodo, 'nombre' => self::MESES[$numero], 'total' => $centavos / 100, 'ordenes' => $ordenes];
            $totalAnual += $centavos;
            $ordenesAnuales += $ordenes;
        }
        // Mantiene el consumo histórico de productos que ahora estén inactivos.
        $consumos = $this->db->table('movimientos_inventario m')
            ->select('p.id AS producto_id,p.codigo,p.nombre,p.unidad,SUM(m.cantidad) AS cantidad,COUNT(*) AS registros')
            ->select('CASE WHEN p.activo THEN 1 ELSE 0 END AS activo', false)
            ->join('productos p', 'p.id = m.producto_id')->where('m.tipo', 'consumo')
            ->where('m.fecha >=', $inicio->format('Y-m-d'))->where('m.fecha <=', $inicio->format('Y-m-t'))
            ->groupBy('p.id,p.codigo,p.nombre,p.unidad,p.activo')->orderBy('p.nombre')->orderBy('p.id')->get()->getResultArray();
        $seleccionado = $mensuales[(int) $partes[2] - 1];
        return ['mes' => $mes, 'anio' => $anio, 'etiqueta' => self::MESES[(int) $partes[2]] . ' de ' . $anio,
            'mensuales' => $mensuales, 'total_anual' => $totalAnual / 100, 'ordenes_anuales' => $ordenesAnuales,
            'total_mes' => $seleccionado['total'], 'ordenes_mes' => $seleccionado['ordenes'], 'consumos' => $consumos];
    }
}
