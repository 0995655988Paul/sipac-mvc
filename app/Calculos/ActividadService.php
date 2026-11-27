<?php

namespace App\Calculos;

class ActividadService
{
    /** Registra acciones concretas; nunca recibe contraseñas ni el cuerpo del formulario. */
    public static function registrar(string $accion, string $detalle = ''): void
    {
        $usuarioId = (int) session('usuario_id');
        if ($usuarioId > 0) {
            db_connect()->table('actividad_usuarios')->insert([
                'usuario_id' => $usuarioId,
                'fecha' => date('Y-m-d H:i:s'),
                'accion' => mb_substr($accion, 0, 160),
                'detalle' => mb_substr($detalle, 0, 500),
            ]);
        }
    }
}
