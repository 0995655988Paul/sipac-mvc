<?php

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Paths;
use RuntimeException;

class ConfiguracionVercelTest extends CIUnitTestCase
{
    private array $variables = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['SIPAC_DEPLOYMENT', 'SIPAC_BASE_URL', 'SIPAC_WRITABLE_PATH', 'VERCEL'] as $nombre) {
            $this->variables[$nombre] = [getenv($nombre), $_ENV[$nombre] ?? null, $_SERVER[$nombre] ?? null];
            putenv($nombre);
            unset($_ENV[$nombre], $_SERVER[$nombre]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->variables as $nombre => [$sistema, $entorno, $servidor]) {
            putenv($sistema === false ? $nombre : $nombre . '=' . $sistema);
            if ($entorno !== null) {
                $_ENV[$nombre] = $entorno;
            } else {
                unset($_ENV[$nombre]);
            }
            if ($servidor !== null) {
                $_SERVER[$nombre] = $servidor;
            } else {
                unset($_SERVER[$nombre]);
            }
        }
        parent::tearDown();
    }

    public function testVercelConservaSuDominioYProtegeElAcceso(): void
    {
        putenv('SIPAC_DEPLOYMENT=vercel');
        putenv('SIPAC_BASE_URL=https://sipac.example');
        $config = new App();

        self::assertSame('https://sipac.example/', $config->baseURL);
        self::assertSame('', $config->indexPage);
        self::assertTrue($config->forceGlobalSecureRequests);
        self::assertFalse($config->registroHabilitado);
        self::assertSame([], $config->allowedHostnames);
    }

    public function testVercelNoArrancaConUnaUrlInsegura(): void
    {
        putenv('SIPAC_DEPLOYMENT=vercel');
        putenv('SIPAC_BASE_URL=http://sipac.example/');
        $this->expectException(RuntimeException::class);
        new App();
    }

    public function testBaseUrlNoAceptaCredencialesNiConsultas(): void
    {
        putenv('SIPAC_BASE_URL=https://usuario:secreto@sipac.example/?destino=otro');
        $this->expectException(RuntimeException::class);
        new App();
    }

    public function testLaCarpetaTemporalNoCambiaLaCarpetaPublica(): void
    {
        putenv('SIPAC_WRITABLE_PATH=/tmp/sipac-pruebas/');
        $config = new Paths();
        self::assertSame('/tmp/sipac-pruebas', $config->writableDirectory);
        self::assertStringEndsWith('/Pantallas', $config->viewDirectory);
    }

    public function testNoSePermiteUnaCarpetaTemporalRelativa(): void
    {
        putenv('SIPAC_WRITABLE_PATH=writable');
        $this->expectException(RuntimeException::class);
        new Paths();
    }
}
