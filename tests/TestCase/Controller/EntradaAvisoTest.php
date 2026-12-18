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
}
