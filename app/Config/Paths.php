<?php

namespace Config;

// Rutas de las carpetas del proyecto.
class Paths
{
    // Carpeta del framework.
    public string $systemDirectory = __DIR__ . '/../../vendor/codeigniter4/framework/system';

    /**
     * Carpeta de la aplicación.
     * @see http://codeigniter.com/user_guide/general/managing_apps.html
     */
    public string $appDirectory = __DIR__ . '/..';

    // Carpeta con permisos de escritura.
    public string $writableDirectory = __DIR__ . '/../../writable';

    // Carpeta de pruebas.
    public string $testsDirectory = __DIR__ . '/../../tests';

    // Carpeta de vistas.
    public string $viewDirectory = __DIR__ . '/../Pantallas';

    // Carpeta del archivo .env; debe ser privada.
    public string $envDirectory = __DIR__ . '/../../';

    public function __construct()
    {
        // Esta variable se lee antes de cargar .env: se configura en el servidor.
        $ruta = getenv('SIPAC_WRITABLE_PATH');
        if (is_string($ruta) && $ruta !== '') {
            if (! str_starts_with($ruta, '/') || rtrim($ruta, '/') === '' || str_contains($ruta, "\0")) {
                throw new \RuntimeException('SIPAC_WRITABLE_PATH debe ser una carpeta absoluta.');
            }
            $this->writableDirectory = rtrim($ruta, '/');
        }
    }
}
