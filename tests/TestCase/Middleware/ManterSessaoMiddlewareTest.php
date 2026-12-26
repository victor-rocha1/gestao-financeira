<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Fechar o navegador não encerra a sessão (decisão do Victor na HU-02): o cookie da sessão
 * vale 7 dias e é renovado a cada pedido. Dados fictícios.
 */
class ManterSessaoMiddlewareTest extends TestCase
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
        $this->conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'pessoal']);
        $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);
    }

    protected function tearDown(): void
    {
        $this->conexao->rollback();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function cookieDaSessao(): array
    {
        $nome = (string)session_name();
        $cookie = $this->_response->getCookie($nome);
        $this->assertNotNull($cookie, "A resposta não renova o cookie $nome.");

        return $cookie;
    }

    public function testCookieDaSessaoValeSeteDias(): void
    {
        $this->get('/pessoal');

        $cookie = $this->cookieDaSessao();
        $this->assertEqualsWithDelta(DateTime::now()->getTimestamp() + 7 * 86400, $cookie['expires'], 60);
        $this->assertNotSame('', $cookie['value']);
    }

    public function testCookieDaSessaoEProtegido(): void
    {
        $this->get('/pessoal');

        $cookie = $this->cookieDaSessao();
        $this->assertTrue($cookie['httponly']);
        $this->assertSame('Lax', $cookie['samesite']);
        $this->assertSame('/', $cookie['path']);
        $this->assertFalse($cookie['secure']);
    }

    public function testEmHttpsOCookieESeguro(): void
    {
        $this->configRequest(['environment' => ['HTTPS' => 'on']]);

        $this->get('/pessoal');

        $this->assertTrue($this->cookieDaSessao()['secure']);
    }
}
