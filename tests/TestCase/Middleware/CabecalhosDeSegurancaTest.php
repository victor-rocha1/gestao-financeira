<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Middleware\CabecalhosDeSegurancaMiddleware;
use App\Test\TestCase\ComoEmProducaoTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Portas fechadas antes de existir dado real (HT-05): noindex em tudo, HTTPS obrigatório,
 * CSRF ativo e política de conteúdo restrita.
 */
class CabecalhosDeSegurancaTest extends TestCase
{
    use ComoEmProducaoTrait;
    use IntegrationTestTrait;

    private const POLITICA = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
        . "font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; "
        . "form-action 'self' https://accounts.google.com";

    protected function setUp(): void
    {
        parent::setUp();
        $this->comoEmProducao();
    }

    private function assertCabecalhosDeSeguranca(): void
    {
        $this->assertHeader('Content-Security-Policy', self::POLITICA . '; upgrade-insecure-requests');
        $this->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertHeader('X-Frame-Options', 'deny');
        $this->assertHeader('Referrer-Policy', 'same-origin');
        $this->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
    }

    public function testPoliticaDaEntradaEEstaMesma(): void
    {
        $this->assertSame(self::POLITICA, CabecalhosDeSegurancaMiddleware::politica(producao: false));
        $this->assertSame(self::POLITICA . '; upgrade-insecure-requests', CabecalhosDeSegurancaMiddleware::politica(producao: true));
    }

    public function testEntradaTemOsCabecalhos(): void
    {
        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertCabecalhosDeSeguranca();
        $this->assertHeader('Strict-Transport-Security', 'max-age=86400');
        $this->assertResponseContains('<meta name="robots" content="noindex, nofollow">');
    }

    public function testPaginaDeErroTambem(): void
    {
        $this->get('/nao-existe');

        $this->assertResponseCode(404);
        $this->assertCabecalhosDeSeguranca();
        $this->assertHeader('Strict-Transport-Security', 'max-age=86400');
        $this->assertResponseContains('<meta name="robots" content="noindex, nofollow">');
    }

    /**
     * Na Hostinger, o LiteSpeed entrega CSS, JavaScript, fontes e imagens sem passar pelo PHP:
     * os cabeçalhos desses arquivos vêm do webroot/.htaccess.
     */
    public function testArquivosTambemNaoSaoIndexados(): void
    {
        $htaccess = (string)file_get_contents(WWW_ROOT . '.htaccess');

        $this->assertStringContainsString('<IfModule mod_headers.c>', $htaccess);
        $this->assertStringContainsString('Header always set X-Robots-Tag "noindex, nofollow"', $htaccess);
        $this->assertStringContainsString('Header always set X-Content-Type-Options "nosniff"', $htaccess);
    }

    /**
     * O Host é conferido antes do redirecionamento para https: um Host falso não vira um
     * redirecionamento para fora.
     */
    public function testHostFalsoNaoViraRedirecionamento(): void
    {
        $this->comoEmProducao(https: false);
        $this->_request['environment']['HTTP_HOST'] = 'outro.exemplo.invalido';

        $this->get('/entrar');

        $this->assertResponseCode(400);
        $this->assertSame('', $this->_response->getHeaderLine('Location'));
    }

    public function testHttpVaiParaHttps(): void
    {
        $this->comoEmProducao(https: false);

        $this->get('/entrar?redirect=%2Fvr');

        $this->assertResponseCode(301);
        $this->assertHeader('Location', self::ENDERECO . '/entrar?redirect=%2Fvr');
    }

    public function testPostPorHttpERecusado(): void
    {
        $this->comoEmProducao(https: false);
        $this->enableCsrfToken();

        $this->post('/entrar/google');

        $this->assertResponseCode(400);
    }

    public function testCsrfAtivo(): void
    {
        $this->post('/entrar/google');

        $this->assertResponseCode(403);
    }

    public function testCookieDoCsrfSoPorHttps(): void
    {
        $this->get('/entrar');

        $cookie = $this->_response->getCookie('csrfToken');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie['secure']);
        $this->assertTrue($cookie['httponly']);
        $this->assertSame('Lax', $cookie['samesite']);
    }

    /**
     * No computador, com debug, http funciona e não há HSTS (ele prenderia o localhost no https).
     */
    public function testNoComputadorHttpFunciona(): void
    {
        $this->comoNoComputador();

        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertHeaderContains('Content-Security-Policy', "script-src 'self'");
        $this->assertHeaderNotContains('Content-Security-Policy', 'upgrade-insecure-requests');
        $this->assertSame('', $this->_response->getHeaderLine('Strict-Transport-Security'));
        $this->assertCookieNotSecure();
    }

    private function assertCookieNotSecure(): void
    {
        $cookie = $this->_response->getCookie('csrfToken');
        $this->assertNotNull($cookie);
        $this->assertFalse($cookie['secure']);
    }

    /**
     * A página de erro do CakePHP com debug usa script e estilo inline: no computador ela fica
     * sem a política, para continuar legível. No servidor, toda página tem a política.
     */
    public function testErroNoComputadorSemPolitica(): void
    {
        $this->comoNoComputador();

        $this->get('/nao-existe');

        $this->assertResponseCode(404);
        $this->assertSame('', $this->_response->getHeaderLine('Content-Security-Policy'));
        $this->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
