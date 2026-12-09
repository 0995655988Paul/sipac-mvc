<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CrearAnalisisPresupuestarios extends Migration
{
    public function up()
    {
        $id = ['type' => 'INTEGER', 'constraint' => 11, 'unsigned' => true];
        $this->forge->addField([
            'id' => $id + ['auto_increment' => true],
            'fecha' => ['type' => 'DATE'],
            'monto' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'origen' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'SIMULADO'],
            'descripcion' => ['type' => 'VARCHAR', 'constraint' => 180],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['fecha', 'origen']);
        $this->forge->createTable('referencias_presupuestarias', true);

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'plan_id' => $id, 'usuario_id' => $id,
            'fecha' => ['type' => 'DATETIME'],
            'version_metodo' => ['type' => 'VARCHAR', 'constraint' => 40],
            'resultado_json' => ['type' => 'TEXT'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('plan_id');
        $this->forge->addForeignKey('plan_id', 'planes_compra', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('usuario_id', 'usuarios', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('analisis_presupuestarios', true);
    }

    public function down()
    {
        $this->forge->dropTable('analisis_presupuestarios', true);
        $this->forge->dropTable('referencias_presupuestarias', true);
    }
}
