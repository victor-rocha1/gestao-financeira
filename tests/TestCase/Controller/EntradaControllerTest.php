<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Depois do login, a entrada abre o último perfil usado naquele aparelho (cookie ultimo_perfil).
 */
class EntradaControllerTest extends TestCase
{
    use IntegrationTestTrait;

    private Connection $conexao;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();
        $this->conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $usuario = (int)$this->conexao->getDriver()->lastInsertId();
        $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);
    }

    protected function tearDown(): void
    {
        $this->conexao->rollback();
        parent::tearDown();
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->session(['Auth' => null]);
        $this->get('/');

        $this->assertRedirectContains('/entrar');
    }

    public function testSemCookieAbreOPessoal(): void
    {
        $this->get('/');

        $this->assertRedirect('/pessoal');
    }

    public function testAbreOUltimoPerfil(): void
    {
        $this->cookie('ultimo_perfil', 'vr');
        $this->get('/');

        $this->assertRedirect('/vr');
    }

    public function testCookieEstranhoAbreOPessoal(): void
    {
        $this->cookie('ultimo_perfil', '//exemplo.invalido');
        $this->get('/');

        $this->assertRedirect('/pessoal');
    }
}
