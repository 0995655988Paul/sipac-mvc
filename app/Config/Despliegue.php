<?php

namespace Config;

final class Despliegue
{
    public static function esVercel(): bool
    {
        return env('SIPAC_DEPLOYMENT') === 'vercel' || (string) env('VERCEL', '') === '1';
    }
}
