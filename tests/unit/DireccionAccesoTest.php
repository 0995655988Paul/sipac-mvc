<?php

namespace Tests\Unit;

use CodeIgniter\HTTP\SiteURIFactory;
use CodeIgniter\Superglobals;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use PHPUnit\Framework\Attributes\DataProvider;

class DireccionAccesoTest extends CIUnitTestCase
{
    public static function direcciones(): array
    {
        return [
            'localhost conserva su sesión' => ['localhost', 'localhost'],
            'IP local conserva su sesión' => ['127.0.0.1', '127.0.0.1'],
            'dominio no autorizado usa la dirección configurada' => ['otro.example', '127.0.0.1'],
        ];
    }

    #[DataProvider('direcciones')]
    public function testFormularioYDestinoConservanElDominioLocal(string $host, string $esperado): void
    {
        $config = new App();
        $config->baseURL = 'http://127.0.0.1:8080/';
        $config->indexPage = '';
        $factory = new SiteURIFactory($config, new Superglobals());
        $uri = $factory->createFromString('http://' . $host . ':8080/');
        $origen = 'http://' . $esperado . ':8080/';

        self::assertSame($origen . 'login', $uri->siteUrl('login'));
        self::assertSame($origen . 'panel', $uri->siteUrl('panel'));
        self::assertSame($origen . 'css/sipac.css', $uri->baseUrl('css/sipac.css'));
    }
}
