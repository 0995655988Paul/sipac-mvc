<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class IdentificarCotizacionesDePractica extends Migration
{
    public function up()
    {
        $this->forge->addColumn('cotizaciones', [
            'origen' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'MANUAL'],
        ]);

        // Las ofertas de los tres proveedores ficticios anteriores son ejercicios.
        $proveedores = $this->db->table('proveedores')->select('id')
            ->whereIn('identificacion_fiscal', ['1799000012001', '1799000020001', '1799000039001'])
            ->get()->getResultArray();
        if ($proveedores !== []) {
            $this->db->table('cotizaciones')->whereIn('proveedor_id', array_column($proveedores, 'id'))
                ->update(['origen' => 'EJEMPLO']);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('cotizaciones', 'origen');
    }
}
