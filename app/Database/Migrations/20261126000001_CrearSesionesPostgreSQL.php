<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CrearSesionesPostgreSQL extends Migration
{
    public function up()
    {
        if ($this->db->getPlatform() !== 'Postgre') {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'VARCHAR', 'constraint' => 128],
            'ip_address' => ['type' => 'VARCHAR', 'constraint' => 45],
            'timestamp' => ['type' => 'TIMESTAMP', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'data' => ['type' => 'BYTEA'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('timestamp');
        $this->forge->createTable('sipac_sesiones', true);
    }

    public function down()
    {
        if ($this->db->getPlatform() === 'Postgre') {
            $this->forge->dropTable('sipac_sesiones', true);
        }
    }
}
