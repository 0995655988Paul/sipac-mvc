<?php

namespace App\Acciones;

use App\Calculos\InventarioService;
use App\Seguridad\Permisos;

class Admin extends BaseController
{
    public function index()
    {
        $db = db_connect();
        if (! Permisos::esAdministrador()) {
            $filas = $db->table('solicitudes_materiales')->select('estado,COUNT(*) AS cantidad')
                ->where('usuario_id', (int) session('usuario_id'))->groupBy('estado')->get()->getResultArray();
            return view('departamento/panel', ['titulo' => 'Mi departamento', 'conteos' => array_column($filas, 'cantidad', 'estado')]);
        }
        $saldos = (new InventarioService())->saldos();
        $productosActivos = $db->table('productos')->select('id')->where('activo', true)->get()->getResultArray();
        $saldosActivos = array_intersect_key($saldos, array_flip(array_column($productosActivos, 'id')));
        $planes = $db->table('planes_compra p')->select('p.id,p.fecha_generacion,p.estado,b.periodo,b.monto_autorizado')
            ->join('presupuestos b', 'b.id = p.presupuesto_id')->orderBy('p.id', 'DESC')->limit(5)->get()->getResultArray();
        $autorizado = (float) ($db->table('presupuestos')->selectSum('monto_autorizado')->get()->getRow('monto_autorizado') ?? 0);
        $comprometido = (float) ($db->table('ordenes_compra')->selectSum('total')->where('estado !=', 'CANCELADA')->get()->getRow('total') ?? 0);

        return view('admin/panel', [
            'titulo' => 'Panel de administración',
            'metricas' => [
                'productos' => $db->table('productos')->where('activo', true)->countAllResults(),
                'proveedores' => $db->table('proveedores')->where('activo', true)->countAllResults(),
                'planes' => $db->table('planes_compra')->countAllResults(),
                'stock' => array_sum($saldosActivos),
            ],
            'planes' => $planes,
            'presupuesto' => ['autorizado' => $autorizado, 'comprometido' => $comprometido, 'disponible' => max(0, $autorizado - $comprometido)],
        ]);
    }
}
