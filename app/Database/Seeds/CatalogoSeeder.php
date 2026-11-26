<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class CatalogoSeeder extends Seeder
{
    public function run()
    {
        $db = $this->db;

        if ($db->table('usuarios')->countAllResults() === 0) {
            $correo = 'admin@sipac.local';
            $clave = 'Admin123!';
            if (ENVIRONMENT === 'production') {
                $correo = (string) env('SIPAC_ADMIN_CORREO', '');
                $clave = (string) env('SIPAC_ADMIN_CLAVE', '');
                if (! filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($clave) < 12 || strlen($clave) > 72) {
                    throw new \RuntimeException('Define SIPAC_ADMIN_CORREO y SIPAC_ADMIN_CLAVE (12–72 caracteres) antes de crear la cuenta de producción.');
                }
            }
            $db->table('usuarios')->insert([
                'nombre' => 'Administrador SIPAC',
                'correo' => $correo,
                'clave_hash' => password_hash($clave, PASSWORD_BCRYPT),
                'rol' => 'ADMIN',
                'activo' => true,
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
