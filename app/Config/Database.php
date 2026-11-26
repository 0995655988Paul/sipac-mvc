<?php

namespace Config;

use CodeIgniter\Database\Config;

// Configuración de la base de datos.
class Database extends Config
{
    // Carpeta de migraciones y datos iniciales.
    public string $filesPath = APPPATH . 'Database' . DIRECTORY_SEPARATOR;

    // Conexión predeterminada.
    public string $defaultGroup = 'default';

    /**
     * Conexión local; .env define SQLite.
     * @var array<string, mixed>
     */
    public array $default = [
        'DSN'          => '',
        'hostname'     => 'localhost',
        'username'     => '',
        'password'     => '',
        'database'     => '',
        'DBDriver'     => 'SQLite3',
        'DBPrefix'     => '',
        'pConnect'     => false,
        'DBDebug'      => true,
        'charset'      => 'utf8',
        'DBCollat'     => '',
        'swapPre'      => '',
        'encrypt'      => false,
        'compress'     => false,
        'strictOn'     => false,
        'failover'     => [],
        'port'         => 3306,
        'foreignKeys'  => true,
        'numberNative' => false,
        'foundRows'    => false,
        'dateFormat'   => [
            'date'     => 'Y-m-d',
            'datetime' => 'Y-m-d H:i:s',
            'time'     => 'H:i:s',
        ],
    ];

    /**
     * Base en memoria para las pruebas.
     * @var array<string, mixed>
     */
    public array $tests = [
        'DSN'         => '',
        'hostname'    => '127.0.0.1',
        'username'    => '',
        'password'    => '',
        'database'    => ':memory:',
        'DBDriver'    => 'SQLite3',
        'DBPrefix'    => 'db_',  // Prefijo exclusivo de pruebas.
        'pConnect'    => false,
        'DBDebug'     => true,
        'charset'     => 'utf8',
        'DBCollat'    => '',
        'swapPre'     => '',
        'encrypt'     => false,
        'compress'    => false,
        'strictOn'    => true,
        'failover'    => [],
        'port'        => 3306,
        'foreignKeys' => true,
        'busyTimeout' => 1000,
        'synchronous' => null,
        'dateFormat'  => [
            'date'     => 'Y-m-d',
            'datetime' => 'Y-m-d H:i:s',
            'time'     => 'H:i:s',
        ],
    ];

    public function __construct()
    {
        parent::__construct();

        if (ENVIRONMENT === 'testing') {
            $this->defaultGroup = 'tests';
            return;
        }

        // La conexión directa conserva los bloqueos de las sesiones PostgreSQL.
        $url = '';
        foreach (['SIPAC_DATABASE_URL', 'DATABASE_URL_UNPOOLED', 'DATABASE_URL'] as $variable) {
            $url = trim((string) env($variable, ''));
            if ($url !== '') {
                break;
            }
        }
        if ($url !== '') {
            $partes = parse_url($url);
            if ($partes === false || ! in_array($partes['scheme'] ?? '', ['postgres', 'postgresql'], true)
                || empty($partes['host']) || empty($partes['path']) || $partes['path'] === '/' || isset($partes['fragment'])) {
                throw new \RuntimeException('Configura una URL PostgreSQL válida para SIPAC.');
            }
            parse_str($partes['query'] ?? '', $parametros);
            $host = $parametros['host'] ?? $partes['host'];
            if (! is_string($host)) {
                throw new \RuntimeException('Configura una URL PostgreSQL válida para SIPAC.');
            }
            if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
                $host = substr($host, 1, -1);
            }
            $local = str_starts_with($host, '/') || in_array($host, ['localhost', '127.0.0.1', '::1'], true);
            if (! $local && ! in_array($parametros['sslmode'] ?? 'require', ['require', 'verify-ca', 'verify-full'], true)) {
                throw new \RuntimeException('La conexión PostgreSQL remota de SIPAC debe usar TLS.');
            }
            $conexion = [
                'host' => $host,
                'port' => (string) ($partes['port'] ?? 5432),
                'dbname' => rawurldecode(substr($partes['path'], 1)),
                'user' => rawurldecode($partes['user'] ?? ''),
                'password' => rawurldecode($partes['pass'] ?? ''),
                'sslmode' => $parametros['sslmode'] ?? 'require',
                'connect_timeout' => $parametros['connect_timeout'] ?? '10',
            ];
            foreach (['channel_binding', 'options', 'application_name', 'sslrootcert'] as $nombre) {
                if (isset($parametros[$nombre])) {
                    $conexion[$nombre] = $parametros[$nombre];
                }
            }
            $dsn = [];
            foreach ($conexion as $nombre => $valor) {
                if (! is_string($valor) || str_contains($valor, "\0")) {
                    throw new \RuntimeException('Configura una URL PostgreSQL válida para SIPAC.');
                }
                // Escapa valores libpq; las barras evitan que CI reinterprete el DSN como URL.
                $valor = str_replace(['\\', "'", '/'], ['\\\\', "\\'", '\\/'], $valor);
                $dsn[] = $nombre . "='" . $valor . "'";
            }
            $this->default['DBDriver'] = 'Postgre';
            $this->default['DSN'] = implode(' ', $dsn);
            $this->default['hostname'] = $host;
            $this->default['database'] = $conexion['dbname'];
            $this->default['port'] = (int) $conexion['port'];
            $this->default['charset'] = 'utf8';
            $this->default['DBCollat'] = '';
            $this->default['pConnect'] = false;
            $this->default['DBDebug'] = ENVIRONMENT !== 'production';
        } elseif (Despliegue::esVercel()) {
            throw new \RuntimeException('Configura SIPAC_DATABASE_URL con una base PostgreSQL persistente antes de ejecutar SIPAC en Vercel.');
        }
    }
}
