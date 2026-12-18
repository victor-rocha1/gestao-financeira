<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Sessão com versão antiga (Sair de todos os aparelhos, HU-05) ou de usuário que não existe
 * mais é encerrada no próximo pedido, e a entrada avisa (HU-02). Dados fictícios.
 */
class VersaoDaSessaoMiddlewareTest extends TestCase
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

    private Connection $conexao;

    private int $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();
        $this->conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $this->usuario = (int)$this->conexao->getDriver()->lastInsertId();
        $this->conexao->insert('perfis', ['user_id' => $this->usuario, 'codigo' => 'pessoal']);
    }

    protected function tearDown(): void
    {
        $this->conexao->rollback();
        parent::tearDown();
    }

    private function assertSessaoEncerrada(): void
    {
        $this->assertRedirect('/entrar');
        $this->assertSession(null, 'Auth');
        $this->assertSession('sessao_encerrada', 'Entrada.aviso');
        $this->assertCookieApagado('sessao_aberta');
    }

    public function testVersaoIgualSegue(): void
    {
        $this->session(['Auth' => ['id' => $this->usuario, 'versao_sessao' => 1]]);

        $this->get('/pessoal');

        $this->assertResponseOk();
    }

    public function testVersaoAntigaEncerra(): void
    {
        $this->conexao->update('users', ['versao_sessao' => 2], ['id' => $this->usuario]);
        $this->session(['Auth' => ['id' => $this->usuario, 'versao_sessao' => 1]]);
        $this->cookie('sessao_aberta', '1');

        $this->get('/pessoal');

        $this->assertSessaoEncerrada();
    }

    public function testSessaoSemVersaoEncerra(): void
    {
        $this->session(['Auth' => ['id' => $this->usuario]]);

        $this->get('/pessoal');

        $this->assertSessaoEncerrada();
    }

    public function testUsuarioApagadoEncerra(): void
    {
        $this->session(['Auth' => ['id' => $this->usuario + 1000, 'versao_sessao' => 1]]);

        $this->get('/');

        $this->assertSessaoEncerrada();
    }

    public function testSemLoginNaoAge(): void
    {
        $this->get('/entrar');

        $this->assertResponseOk();
        $this->assertSession(null, 'Entrada.aviso');
    }
}
