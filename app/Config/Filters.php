<?php

namespace Config;

use CodeIgniter\Config\Filters as BaseFilters;
use CodeIgniter\Filters\Cors;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\Filters\ForceHTTPS;
use CodeIgniter\Filters\Honeypot;
use CodeIgniter\Filters\InvalidChars;
use CodeIgniter\Filters\PageCache;
use CodeIgniter\Filters\PerformanceMetrics;
use CodeIgniter\Filters\SecureHeaders;

class Filters extends BaseFilters
{
    /**
     * Nombres de los filtros.
     * @var array<string, class-string|list<class-string>>
     */
    public array $aliases = [
        'auth'          => \App\Seguridad\AuthFilter::class,
        'admin'         => \App\Seguridad\AdminFilter::class,
        'actividad'     => \App\Seguridad\ActividadFilter::class,
        'csrf'          => \App\Seguridad\FormularioFilter::class,
        'toolbar'       => DebugToolbar::class,
        'honeypot'      => Honeypot::class,
        'invalidchars'  => InvalidChars::class,
        'secureheaders' => SecureHeaders::class,
        'cors'          => Cors::class,
        'forcehttps'    => ForceHTTPS::class,
        'pagecache'     => PageCache::class,
        'performance'   => PerformanceMetrics::class,
    ];

    /**
     * Filtros necesarios en todas las peticiones.
     * @see https://codeigniter.com/user_guide/incoming/filters.html#provided-filters
     * @var array{before: list<string>, after: list<string>}
     */
    public array $required = [
        'before' => [],
        'after' => [],
    ];

    /**
     * Filtros globales antes y después de cada petición.
     * @var array{
     *     before: array<string, array{except: list<string>|string}>|list<string>,
     *     after: array<string, array{except: list<string>|string}>|list<string>
     * }
     */
    public array $globals = [
        'before' => [
        ],
        'after' => [
        ],
    ];

    /**
     * Filtros por método HTTP.
     * @var array<string, list<string>>
     */
    public array $methods = [];

    /**
     * Filtros por ruta.
     * @var array<string, array<string, list<string>>>
     */
    public array $filters = [];
}
