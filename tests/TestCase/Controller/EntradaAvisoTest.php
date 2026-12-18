<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Avisos da tela de entrada (HU-02): conta recusada e sessão encerrada. Dados fictícios.
 */
class EntradaAvisoTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * A resposta manda o navegador apagar o cookie (valor vazio e validade no passado).
     */
    private function assertCookieApagado(string $nome): void
    {
        $cookie = $this->_response->getCookie($nome);
        $this->assertNotNull($cookie, "A resposta não mexe no cookie $nome.");
        $this->assertSame('', $cookie['value']);
        $this->assertLessThan(time(), $cookie['expires']);
    }

    public function testContaRecusadaMostraOAvisoNaEntrada(): void
    {
        $this->session(['Entrada' => ['aviso' => 'conta_recusada']]);

        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertResponseContains('aviso-fixo--erro');
        $this->assertResponseContains('<p class="aviso-fixo__titulo">Esta conta não tem acesso</p>');
        $this->assertResponseContains('<p class="aviso-fixo__texto">Entre com a conta autorizada.</p>');
        $this->assertResponseContains('<span>Entrar com o Google</span>');
        $this->assertResponseNotContains('Só a conta autorizada tem acesso.');
    }

    public function testAvisoNaoDizQualContaEACerta(): void
    {
        $this->session(['Entrada' => ['aviso' => 'conta_recusada']]);

        $this->get('/entrar');

        $this->assertResponseNotContains('@');
    }

    public function testAvisoValeUmaVez(): void
    {
        $this->session(['Entrada' => ['aviso' => 'conta_recusada']]);

        $this->get('/entrar');

        $this->assertSession(null, 'Entrada.aviso');
    }

    public function testAvisoDesconhecidoMostraATelaNormal(): void
    {
        $this->session(['Entrada' => ['aviso' => 'outro']]);

        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertResponseNotContains('aviso-fixo');
        $this->assertResponseContains('Só a conta autorizada tem acesso.');
    }

    public function testSessaoEncerradaMostraOAviso(): void
    {
        $this->session(['Entrada' => ['aviso' => 'sessao_encerrada']]);

        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertResponseContains('aviso-fixo--info');
        $this->assertResponseContains('<p class="aviso-fixo__titulo">Sua sessão terminou</p>');
        $this->assertResponseContains('<p class="aviso-fixo__texto">Entre de novo para continuar.</p>');
        $this->assertResponseContains('<span>Entrar com o Google</span>');
        $this->assertResponseContains('Só a conta autorizada tem acesso.');
    }

    public function testCookieSemSessaoMostraSessaoEncerrada(): void
    {
        $this->cookie('sessao_aberta', '1');

        $this->get('/entrar');

        $this->assertResponseContains('<p class="aviso-fixo__titulo">Sua sessão terminou</p>');
        $this->assertCookieApagado('sessao_aberta');
    }

    public function testPrimeiraVisitaNaoMostraAviso(): void
    {
        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertResponseNotContains('aviso-fixo');
    }
}
