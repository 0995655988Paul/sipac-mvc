<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class VincularSolicitudesConPlanes extends Migration
{
    public function up()
    {
        $id = ['type' => 'INTEGER', 'constraint' => 11, 'unsigned' => true];
        $this->forge->addField([
            'id' => $id + ['auto_increment' => true],
            'solicitud_id' => $id,
            'plan_id' => $id,
            // La cotización aprobada conserva precios, cantidades y nombres de esa decisión.
            'resultado_json' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('solicitud_id');
        $this->forge->addUniqueKey('plan_id');
        $this->forge->addForeignKey('solicitud_id', 'solicitudes_materiales', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('plan_id', 'planes_compra', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('cotizaciones_solicitud', true);
    }

    public function down()
    {
        $this->forge->dropTable('cotizaciones_solicitud', true);
    }
}
