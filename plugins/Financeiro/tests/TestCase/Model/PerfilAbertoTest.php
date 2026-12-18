<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Model;

use Cake\TestSuite\TestCase;
use Financeiro\Model\Exception\PerfilNaoDefinidoException;
use Financeiro\Model\PerfilAberto;

/**
 * O perfil aberto na requisição: quem lê sem ele definido recebe erro, nunca "todos".
 */
class PerfilAbertoTest extends TestCase
{
    protected function tearDown(): void
    {
        PerfilAberto::limpar();
        parent::tearDown();
    }

    public function testDefineELe(): void
    {
        PerfilAberto::definir(7);

        $this->assertTrue(PerfilAberto::definido());
        $this->assertSame(7, PerfilAberto::id());
    }

    public function testSemPerfilFalha(): void
    {
        $this->assertFalse(PerfilAberto::definido());
        $this->expectException(PerfilNaoDefinidoException::class);

        PerfilAberto::id();
    }

    public function testLimpar(): void
    {
        PerfilAberto::definir(7);
        PerfilAberto::limpar();

        $this->expectException(PerfilNaoDefinidoException::class);
        PerfilAberto::id();
    }
}
