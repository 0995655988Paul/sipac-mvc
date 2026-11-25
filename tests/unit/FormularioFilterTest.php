<?php

namespace Tests\Unit;

use App\Seguridad\FormularioFilter;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Security\Security;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

class FormularioFilterTest extends CIUnitTestCase
{
    private function solicitud(): IncomingRequest
    {
        $request = service('incomingrequest', config('App'), false);
        $request->setMethod('POST');
        $request->setGlobal('post', []);
        Services::injectMock('request', $request);
        service('language')->setLocale('es');
        session()->set('_ci_previous_url', site_url('/'));

        return $request;
    }

    public function testTokenAntiguoRegresaAlAccesoConMensaje(): void
    {
        $request = $this->solicitud();
        $security = new Security(config('Security'));
        Services::injectMock('security', $security);
        $request->setBody(http_build_query([$security->getTokenName() => 'token-antiguo']));

        $response = (new FormularioFilter())->before($request);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(site_url('/'), $response->getHeaderLine('Location'));
        self::assertStringContainsString('El formulario venció', session()->getFlashdata('error'));
        self::assertFalse(session()->has('usuario_id'));
    }

    public function testTokenActualSeAceptaYSeRenueva(): void
    {
        $request = $this->solicitud();
        $security = new Security(config('Security'));
        Services::injectMock('security', $security);
        $token = $security->getHash();
        $request->setBody(http_build_query([$security->getTokenName() => $token]));

        self::assertNull((new FormularioFilter())->before($request));
        self::assertNotSame($token, $security->getHash());
        self::assertSame($security->getHash(), session()->get($security->getTokenName()));
    }

    public function testAjaxSinTokenSigueRechazado(): void
    {
        $request = $this->solicitud();
        $request->setHeader('X-Requested-With', 'XMLHttpRequest');
        $request->setBody('');
        Services::injectMock('security', new Security(config('Security')));

        $this->expectException(SecurityException::class);
        $this->expectExceptionCode(403);
        (new FormularioFilter())->before($request);
    }

    public function testRespuestaDeFormularioNoSeAlmacenaEnCache(): void
    {
        $request = $this->solicitud();
        $request->setMethod('GET');
        $response = service('response');

        (new FormularioFilter())->after($request, $response);

        self::assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
    }
}
