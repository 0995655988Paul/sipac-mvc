<?php

namespace App\Database\Seeds;

use App\Calculos\RucEcuador;
use CodeIgniter\Database\Seeder;
use RuntimeException;
use Throwable;

/** Recursos de oficina con proveedores reales y cotizaciones de ejemplo. */
class RecursosOficinaSeeder extends Seeder
{
    public function run()
    {
        $db = $this->db;
        $usuario = $db->table('usuarios')->orderBy('id')->get()->getRowArray();
        if ($usuario === null) {
            throw new RuntimeException('Ejecuta DatabaseSeeder para crear primero el usuario de demostración.');
        }

        $productos = [
            ['codigo' => 'ESC-001', 'nombre' => 'Escritorios', 'unidad' => 'unidades', 'stock_seguridad' => 2, 'prioridad' => 2, 'entrada' => 15, 'consumo' => 0],
            ['codigo' => 'PAPEL-002', 'nombre' => 'Papel bond A4', 'unidad' => 'resma', 'stock_seguridad' => 10, 'prioridad' => 2, 'entrada' => 20, 'consumo' => 12],
            ['codigo' => 'SILLA-003', 'nombre' => 'Sillas de oficina', 'unidad' => 'unidades', 'stock_seguridad' => 3, 'prioridad' => 2, 'entrada' => 15, 'consumo' => 3],
            ['codigo' => 'BOLI-004', 'nombre' => 'Bolígrafos azules', 'unidad' => 'unidades', 'stock_seguridad' => 20, 'prioridad' => 2, 'entrada' => 100, 'consumo' => 20],
            ['codigo' => 'CARP-005', 'nombre' => 'Carpetas archivadoras', 'unidad' => 'unidades', 'stock_seguridad' => 10, 'prioridad' => 2, 'entrada' => 40, 'consumo' => 15],
            ['codigo' => 'GRAPA-006', 'nombre' => 'Grapadoras', 'unidad' => 'unidades', 'stock_seguridad' => 2, 'prioridad' => 1, 'entrada' => 8, 'consumo' => 2],
            ['codigo' => 'TINTA-007', 'nombre' => 'Cartucho de tinta HP 667 negro', 'unidad' => 'cartucho', 'stock_seguridad' => 3, 'prioridad' => 3, 'entrada' => 6, 'consumo' => 2],
            ['codigo' => 'RESAL-008', 'nombre' => 'Resaltadores', 'unidad' => 'unidades', 'stock_seguridad' => 6, 'prioridad' => 1, 'entrada' => 24, 'consumo' => 6],
        ];

        // Cada oferta contiene: disponibilidad, precio, adicional unitario y plazo en días.
        // Identidades y contactos públicos verificados el 25/11/2026.
        // Los importes, cantidades y plazos de estas ofertas son ejemplos académicos.
        $proveedores = [
            [
                // dilipa.com.ec/contactenos; Bolsa de Valores de Guayaquil, emisor E.Q2.
                'razon_social' => 'Distribuidora de Libros y Papelería DILIPA Cía. Ltda.', 'identificacion_fiscal' => '1790819515001',
                'contacto' => 'Atención al cliente DILIPA', 'correo' => 'online@dilipa.com.ec', 'telefono' => '022403946',
                'ofertas' => [
                    'ESC-001' => [20, 125.00, 3.00, 3], 'PAPEL-002' => [120, 4.25, 0.10, 2],
                    'SILLA-003' => [30, 72.00, 2.00, 3], 'BOLI-004' => [500, 0.35, 0.00, 2],
                    'CARP-005' => [180, 1.20, 0.00, 2], 'GRAPA-006' => [40, 4.80, 0.10, 2],
                    'TINTA-007' => [30, 19.50, 0.25, 3], 'RESAL-008' => [160, 0.75, 0.00, 2],
                ],
            ],
            [
                // superpaco.com/contact-us y politica-de-privacidad-de-datos-personales.
                'razon_social' => 'PA-CO Comercial e Industrial S.A. · SuperPaco', 'identificacion_fiscal' => '1790040275001',
                'contacto' => 'Servicio al cliente SuperPaco', 'correo' => 'servicioalcliente@pa-co.com', 'telefono' => '023997500',
                'ofertas' => [
                    'ESC-001' => [12, 119.00, 5.00, 7], 'PAPEL-002' => [80, 4.60, 0.00, 1],
                    'SILLA-003' => [18, 68.00, 3.00, 6], 'BOLI-004' => [300, 0.32, 0.02, 4],
                    'CARP-005' => [100, 1.10, 0.05, 4], 'GRAPA-006' => [25, 5.20, 0.00, 1],
                    'TINTA-007' => [20, 18.50, 0.50, 5], 'RESAL-008' => [100, 0.80, 0.00, 1],
                ],
            ],
            [
                // comsucre.com.ec/preguntasfrecuentes; SENAE, listado de OCE, RUC 0991393757001.
                'razon_social' => 'Comercial e Industrial Sucre S.A. COMSUCRE', 'identificacion_fiscal' => '0991393757001',
                'contacto' => 'Atención al cliente COMSUCRE', 'correo' => 'info@comsucre.com', 'telefono' => '043704370',
                'ofertas' => [
                    'ESC-001' => [35, 135.00, 0.00, 1], 'PAPEL-002' => [200, 4.90, 0.00, 1],
                    'SILLA-003' => [45, 78.00, 0.00, 1], 'BOLI-004' => [800, 0.42, 0.00, 1],
                    'CARP-005' => [250, 1.35, 0.00, 1], 'GRAPA-006' => [60, 4.50, 0.20, 3],
                    'TINTA-007' => [45, 20.50, 0.00, 1], 'RESAL-008' => [250, 0.70, 0.02, 3],
                ],
            ],
        ];

        $db->transBegin();
        try {
            // Se archiva la demo anterior sin cambiar el significado de su historial.
            $db->table('productos')->whereIn('codigo', ['ARROZ-001', 'LIMPI-003'])->update(['activo' => false]);
            $db->table('proveedores')->whereIn('identificacion_fiscal', ['1790319857001', '1390012949001', '1790016919001', '0990004196001'])
                ->like('correo', '.test', 'before')->update(['activo' => false]);
            $db->table('proveedores')->whereIn('identificacion_fiscal', ['1799000012001', '1799000020001', '1799000039001'])
                ->like('correo', '.test', 'before')->update(['activo' => false]);

            $productoIds = [];
            foreach ($productos as $producto) {
                $existente = $db->table('productos')->where('codigo', $producto['codigo'])->get()->getRowArray();
                if ($existente === null) {
                    $datos = $producto;
                    unset($datos['entrada'], $datos['consumo']);
                    $db->table('productos')->insert($datos + ['activo' => true]);
                    $productoId = (int) $db->insertID();
                } else {
                    $productoId = (int) $existente['id'];
                }
                $productoIds[$producto['codigo']] = $productoId;

                // Un producto con movimientos conserva su saldo real, incluidos tus escritorios.
                if ($db->table('movimientos_inventario')->where('producto_id', $productoId)->countAllResults() === 0) {
                    $db->table('movimientos_inventario')->insert([
                        'producto_id' => $productoId, 'usuario_id' => $usuario['id'], 'fecha' => date('Y-m-01'),
                        'tipo' => 'entrada', 'cantidad' => $producto['entrada'], 'motivo' => 'Existencias iniciales de oficina · Demo',
                    ]);
                    if ($producto['consumo'] > 0) {
                        $db->table('movimientos_inventario')->insert([
                            'producto_id' => $productoId, 'usuario_id' => $usuario['id'], 'fecha' => date('Y-m-d'),
                            'tipo' => 'consumo', 'cantidad' => $producto['consumo'], 'motivo' => 'Uso en áreas administrativas · Demo',
                        ]);
                    }
                }
            }

            foreach ($proveedores as $proveedor) {
                if (! RucEcuador::esValido($proveedor['identificacion_fiscal'])) {
                    throw new RuntimeException('El RUC del proveedor no pasa la validación.');
                }
                $existente = $db->table('proveedores')->where('identificacion_fiscal', $proveedor['identificacion_fiscal'])->get()->getRowArray();
                if ($existente === null) {
                    $datos = $proveedor;
                    unset($datos['ofertas']);
                    $db->table('proveedores')->insert($datos + ['activo' => true]);
                    $proveedorId = (int) $db->insertID();
                } else {
                    $proveedorId = (int) $existente['id'];
                }

                $cotizacion = $db->table('cotizaciones')->where('proveedor_id', $proveedorId)
                    ->where('origen', 'EJEMPLO')->where('estado', 'VIGENTE')->where('valida_hasta >=', date('Y-m-d'))
                    ->orderBy('id', 'DESC')->get()->getRowArray();
                if ($cotizacion === null) {
                    $db->table('cotizaciones')->insert([
                        'proveedor_id' => $proveedorId, 'fecha_emision' => date('Y-m-d'),
                        'valida_hasta' => date('Y-m-d', strtotime('+45 days')), 'estado' => 'VIGENTE', 'origen' => 'EJEMPLO',
                    ]);
                    $cotizacionId = (int) $db->insertID();
                } else {
                    $cotizacionId = (int) $cotizacion['id'];
                }
                foreach ($proveedor['ofertas'] as $codigo => [$cantidad, $precio, $adicional, $plazo]) {
                    $existe = $db->table('detalle_cotizaciones')->where('cotizacion_id', $cotizacionId)
                        ->where('producto_id', $productoIds[$codigo])->countAllResults();
                    if ($existe === 0) {
                        $db->table('detalle_cotizaciones')->insert([
                            'cotizacion_id' => $cotizacionId, 'producto_id' => $productoIds[$codigo],
                            'cantidad_disponible' => $cantidad, 'precio_unitario' => $precio,
                            'costo_adicional_unitario' => $adicional, 'plazo_dias' => $plazo,
                        ]);
                    }
                }
            }
            if ($db->transStatus() === false) {
                throw new RuntimeException('No se pudo cargar el catálogo de recursos de oficina.');
            }
            $db->transCommit();
        } catch (Throwable $error) {
            $db->transRollback();
            throw $error;
        }
    }
}
