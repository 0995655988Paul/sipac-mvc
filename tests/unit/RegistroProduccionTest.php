<?php

namespace Tests\Unit;

use App\Acciones\Home;
use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;

class RegistroProduccionTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $config = new App();
        $config->registroHabilitado = false;
        Factories::injectMock('config', App::class, $config);
    }

    public function testNoSeMuestraElFormularioDeRegistro(): void
    {
        $this->expectException(PageNotFoundException::class);
        (new Home())->registro();
    }

    public function testNoSePuedeCrearAdministradorEnviandoDirectamenteElFormulario(): void
    {
        $this->expectException(PageNotFoundException::class);
        (new Home())->registrar();
    }
}
