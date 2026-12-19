<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Middleware\VersaoDaSessaoMiddleware;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Sair (HU-05): "Sair" encerra só este aparelho; "Sair de todos os aparelhos" troca a
 * versao_sessao e derruba todas as sessões. Só por POST, com CSRF. Dados fictícios.
 */
class SaidaControllerTest extends TestCase
{
    use IntegrationTestTrait;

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

    private function entrou(): void
    {
        $this->session(['Auth' => ['id' => $this->usuario, 'versao_sessao' => 1]]);
        $this->cookie(VersaoDaSessaoMiddleware::COOKIE, '1');
    }

    private function versao(): int
    {
        return (int)$this->conexao->execute('SELECT versao_sessao FROM users WHERE id = ?', [$this->usuario])->fetchColumn(0);
    }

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

    public function testSairEncerraASessaoEVoltaParaAEntrada(): void
    {
        $this->entrou();
        $this->enableCsrfToken();

        $this->post('/sair');

        $this->assertRedirect('/entrar');
        $this->assertSession(null, 'Auth');
        // Saiu por vontade própria: a entrada não diz "Sua sessão terminou".
        $this->assertSession(null, 'Entrada.aviso');
        $this->assertSame(1, $this->versao());
    }

    public function testSairApagaOCookieDeSessaoAberta(): void
    {
        $this->entrou();
        $this->enableCsrfToken();

        $this->post('/sair');

        $this->assertCookieApagado(VersaoDaSessaoMiddleware::COOKIE);
    }

    public function testSairSoPorPost(): void
    {
        $this->entrou();

        $this->get('/sair');

        $this->assertResponseCode(404);
        $this->assertSession($this->usuario, 'Auth.id');
    }

    public function testSairSemTokenERecusado(): void
    {
        $this->entrou();

        $this->post('/sair');

        $this->assertResponseCode(403);
        $this->assertSession($this->usuario, 'Auth.id');
    }

    public function testSairDeTodosSemLoginVaiParaAEntrada(): void
    {
        $this->enableCsrfToken();

        $this->post('/sair-de-todos');

        $this->assertRedirectContains('/entrar');
        $this->assertSame(1, $this->versao());
    }

    /**
     * Sessão já vencida (aba aberta por muito tempo) ou clique duplo: quem pediu para sair
     * sai sem ouvir "Sua sessão terminou".
     */
    public function testSairSemSessaoTambemSaiSemAviso(): void
    {
        $this->cookie(VersaoDaSessaoMiddleware::COOKIE, '1');
        $this->enableCsrfToken();

        $this->post('/sair');

        $this->assertRedirect('/entrar');
        $this->assertSession(null, 'Entrada.aviso');
        $this->assertCookieApagado(VersaoDaSessaoMiddleware::COOKIE);
    }

    public function testSairDeTodosAumentaAVersao(): void
    {
        $this->entrou();
        $this->enableCsrfToken();

        $this->post('/sair-de-todos');

        $this->assertSame(2, $this->versao());
    }

    public function testSairDeTodosEncerraEsteAparelhoComAviso(): void
    {
        $this->entrou();
        $this->enableCsrfToken();

        $this->post('/sair-de-todos');

        $this->assertRedirect('/entrar');
        $this->assertSession(null, 'Auth');
        // O Design pede a tela "Sessão encerrada" depois de sair de todos os aparelhos.
        $this->assertSession('sessao_encerrada', 'Entrada.aviso');
        $this->assertCookieApagado(VersaoDaSessaoMiddleware::COOKIE);
    }

    public function testSairDeTodosSoPorPostComToken(): void
    {
        $this->entrou();

        $this->get('/sair-de-todos');
        $this->assertResponseCode(404);
        $this->post('/sair-de-todos');
        $this->assertResponseCode(403);

        $this->assertSame(1, $this->versao());
    }

    public function testOutroAparelhoCaiEmSessaoEncerrada(): void
    {
        $this->entrou();
        $this->enableCsrfToken();
        $this->post('/sair-de-todos');

        // Outro aparelho, ainda com a sessão da versão antiga.
        $this->entrou();
        $this->get('/pessoal');

        $this->assertRedirect('/entrar');
        $this->assertSession(null, 'Auth');
        $this->assertSession('sessao_encerrada', 'Entrada.aviso');
    }
}
