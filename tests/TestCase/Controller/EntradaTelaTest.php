<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Tela de entrada (Figma Co-entrar e Ce-entrar): um botão só, sem nenhum dado da conta.
 */
class EntradaTelaTest extends TestCase
{
    use IntegrationTestTrait;

    public function testTelaDeEntradaTemSoOBotaoDoGoogle(): void
    {
        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertResponseContains('>Entrar</h1>');
        $this->assertResponseContains('Use a sua conta Google.');
        $this->assertResponseContains('Só a conta autorizada tem acesso.');
        $this->assertSame(1, substr_count((string)$this->_response->getBody(), '<button'));
        $this->assertResponseContains('<span>Entrar com o Google</span>');
        $this->assertResponseContains('action="/entrar/google"');
        $this->assertResponseContains('name="_csrfToken"');
    }

    /**
     * Antes de entrar não há preferência de ninguém: a tela é sempre a clara do Figma.
     */
    public function testTelaDeEntradaSempreClara(): void
    {
        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertResponseContains('<html lang="pt-BR">');
        $this->assertResponseNotContains('data-tema');
    }

    public function testTelaDeEntradaNaoMostraDadosDaConta(): void
    {
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        try {
            $conexao->insert('users', ['name' => 'Nome Fictício', 'email' => 'pessoa@exemplo.invalido']);
            $this->get('/entrar');
        } finally {
            $conexao->rollback();
        }

        $this->assertResponseOk();
        $this->assertResponseNotContains('pessoa@exemplo.invalido');
        $this->assertResponseNotContains('Nome Fictício');
    }

    public function testQuemJaEntrouVaiParaOInicio(): void
    {
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        try {
            $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
            $usuario = (int)$conexao->getDriver()->lastInsertId();
            $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);

            $this->get('/entrar');
        } finally {
            $conexao->rollback();
        }

        $this->assertRedirect('/');
    }

    public function testLevaOLinkPedidoNoFormulario(): void
    {
        $this->get('/entrar?redirect=%2Fvr');

        $this->assertResponseContains('name="redirect" value="/vr"');
    }
}
