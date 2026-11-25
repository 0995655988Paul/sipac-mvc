<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class CatalogoSeeder extends Seeder
{
    public function run()
    {
        $db = $this->db;

        if ($db->table('usuarios')->countAllResults() === 0) {
            $db->table('usuarios')->insert([
                'nombre' => 'Administrador SIPAC',
                'correo' => 'admin@sipac.local',
                'clave_hash' => password_hash('Admin123!', PASSWORD_BCRYPT),
                'rol' => 'ADMIN',
                'activo' => 1,
            ]);
        }

        if ($db->table('presupuestos')->countAllResults() === 0) {
            $db->table('presupuestos')->insertBatch([
                ['periodo' => date('Y-m'), 'monto_autorizado' => 1500.00],
                ['periodo' => date('Y-m', strtotime('+1 month')), 'monto_autorizado' => 1800.00],
            ]);
        }

        $this->call('RecursosOficinaSeeder');
    }
}
