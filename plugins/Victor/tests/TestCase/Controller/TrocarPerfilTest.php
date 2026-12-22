<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Middleware\PerfilDoEnderecoMiddleware;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Trocar de perfil a partir do Pessoal (HU-03): a bolinha abre "Qual perfil abrir?" e o
 * outro perfil leva à mesma seção do outro lado, ou ao Início dele.
 */
class TrocarPerfilTest extends TestCase
{
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const POPUP = "//dialog[@id='escolher-perfil']//a[contains(@class,'escolher-perfil__cartao')]";

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $usuario = (int)$conexao->getDriver()->lastInsertId();
        $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'pessoal']);
        $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'vr', 'abertura_concluida_em' => '2026-12-31 12:00:00']);
        $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->rollback();
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    /**
     * @return array<string>
     */
    private function destinoDoOutro(): array
    {
        return array_map(
            fn($cartao) => $cartao->getAttribute('href'),
            $this->nos($this->pagina(), self::POPUP . '[not(@aria-current)]'),
        );
    }

    public function testPopupLevaAMesmaSecaoNoOutroPerfil(): void
    {
        $this->get('/pessoal/relatorios');

        $this->assertResponseOk();
        $this->assertSame(['/vr/relatorios'], $this->destinoDoOutro());
    }

    public function testSecaoQueNaoExisteLevaAoInicio(): void
    {
        $this->get('/pessoal/cartoes');

        $this->assertSame(['/vr'], $this->destinoDoOutro());
    }

    public function testPerfilAbertoMarcadoNoPopup(): void
    {
        $this->get('/pessoal/relatorios');

        $aberto = $this->nos($this->pagina(), self::POPUP . "[@aria-current='true']");
        $this->assertCount(1, $aberto);
        $this->assertStringContainsString(Configure::read('identidade.pessoal.nome'), $aberto[0]->textContent);
        $this->assertStringContainsString('Aberto agora', $aberto[0]->textContent);
        $this->assertSame(
            [Configure::read('identidade.pessoal.nome'), Configure::read('identidade.empresa.nome')],
            $this->textos($this->pagina(), self::POPUP . "//*[contains(@class,'escolher-perfil__nome')]"),
        );
    }

    public function testBolinhaAbreOPopupETrocaDiretoSemJavascript(): void
    {
        $this->get('/pessoal/relatorios');

        $bolinha = $this->nos($this->pagina(), "//a[contains(@class,'menu-lateral__perfil')]");
        $this->assertSame('escolher-perfil', $bolinha[0]->getAttribute('data-modal'));
        $this->assertSame('/vr/relatorios', $bolinha[0]->getAttribute('href'));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'topo__perfil')][@href='/vr/relatorios']"));
    }

    public function testMenuMudaDeCor(): void
    {
        $this->get('/pessoal');

        $this->assertResponseContains('victor/css/tema.css');
        $tema = (string)file_get_contents(ROOT . DS . 'plugins' . DS . 'Victor' . DS . 'webroot' . DS . 'css' . DS . 'tema.css');
        $this->assertMatchesRegularExpression('/:root\s*\{\s*--cor-menu:\s*#14233F;/i', $tema);
    }

    public function testLembraOUltimoPerfil(): void
    {
        $this->get('/vr');
        $this->get('/pessoal');
        $ultimo = $this->_response->getCookie(PerfilDoEnderecoMiddleware::COOKIE);
        $this->assertNotNull($ultimo);

        $this->cookie(PerfilDoEnderecoMiddleware::COOKIE, $ultimo['value']);
        $this->get('/');

        $this->assertRedirect('/pessoal');
    }
}
