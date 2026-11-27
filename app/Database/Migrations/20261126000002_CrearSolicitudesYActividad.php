<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CrearSolicitudesYActividad extends Migration
{
    public function up()
    {
        $id = ['type' => 'INTEGER', 'constraint' => 11, 'unsigned' => true];
        $this->forge->addField([
            'id' => $id + ['auto_increment' => true],
            'usuario_id' => $id,
            'fecha' => ['type' => 'DATETIME'],
            'estado' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'PENDIENTE'],
            'justificacion' => ['type' => 'TEXT'],
            'observacion' => ['type' => 'TEXT', 'null' => true],
            'resuelto_por' => $id + ['null' => true],
            'fecha_resolucion' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['usuario_id', 'estado']);
        $this->forge->addForeignKey('usuario_id', 'usuarios', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('resuelto_por', 'usuarios', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('solicitudes_materiales', true);

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'solicitud_id' => $id, 'producto_id' => $id,
            'cantidad' => ['type' => 'INTEGER', 'constraint' => 11],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['solicitud_id', 'producto_id']);
        $this->forge->addForeignKey('solicitud_id', 'solicitudes_materiales', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('producto_id', 'productos', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('detalles_solicitud', true);

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'usuario_id' => $id,
            'fecha' => ['type' => 'DATETIME'],
            'accion' => ['type' => 'VARCHAR', 'constraint' => 160],
            'detalle' => ['type' => 'VARCHAR', 'constraint' => 500, 'default' => ''],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['usuario_id', 'fecha']);
        $this->forge->addForeignKey('usuario_id', 'usuarios', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('actividad_usuarios', true);
    }

    public function down()
    {
        $this->forge->dropTable('actividad_usuarios', true);
        $this->forge->dropTable('detalles_solicitud', true);
        $this->forge->dropTable('solicitudes_materiales', true);
    }
}
