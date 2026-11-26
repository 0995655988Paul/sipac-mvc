<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class App extends BaseConfig
{
    // URL principal; debe terminar en /.
    public string $baseURL = 'http://localhost:8080/';

    /**
     * Conserva el dominio local en formularios y enlaces para mantener la sesión.
     * @var list<string>
     */
    public array $allowedHostnames = ENVIRONMENT === 'production' ? [] : ['localhost', '127.0.0.1'];

    // El registro público crea administradores; solo se permite en la demo local.
    public bool $registroHabilitado = ENVIRONMENT !== 'production';

    // Archivo de entrada de la aplicación.
    public string $indexPage = 'index.php';

    // Variable del servidor que contiene la URL.
    public string $uriProtocol = 'REQUEST_URI';

    // Caracteres permitidos en las URLs.
    public string $permittedURIChars = 'a-z 0-9~%.:_\-';

    // Idioma predeterminado.
    public string $defaultLocale = 'es';

    // Detecta el idioma del navegador.
    public bool $negotiateLocale = false;

    /**
     * Idiomas disponibles, en orden de prioridad.
     * @var list<string>
     */
    public array $supportedLocales = ['es'];

    // Zona horaria de la aplicación.
    public string $appTimezone = 'America/Guayaquil';

    // Codificación de caracteres.
    public string $charset = 'UTF-8';

    // Redirige todas las peticiones a HTTPS.
    public bool $forceGlobalSecureRequests = false;

    /**
     * Proxies de confianza y su cabecera de IP.
     * @var array<string, string>
     */
    public array $proxyIPs = [];

    // Activa las restricciones de origen de contenido (CSP).
    public bool $CSPEnabled = false;

    public function __construct()
    {
        parent::__construct();
        $url = (string) env('SIPAC_BASE_URL', '');
        if ($url !== '') {
            $partes = parse_url($url);
            if ($partes === false || ! filter_var($url, FILTER_VALIDATE_URL)
                || ! in_array($partes['scheme'] ?? '', ['http', 'https'], true)
                || isset($partes['user']) || isset($partes['query']) || isset($partes['fragment'])) {
                throw new \RuntimeException('Configura SIPAC_BASE_URL con la dirección pública de SIPAC.');
            }
            $this->baseURL = rtrim($url, '/') . '/';
        }
        if (Despliegue::esVercel()) {
            if ($url === '' || ($partes['scheme'] ?? '') !== 'https') {
                throw new \RuntimeException('SIPAC_BASE_URL debe ser la dirección HTTPS del proyecto en Vercel.');
            }
            $this->indexPage = '';
            $this->forceGlobalSecureRequests = true;
            $this->registroHabilitado = false;
            $this->allowedHostnames = [];
        }
    }
}
