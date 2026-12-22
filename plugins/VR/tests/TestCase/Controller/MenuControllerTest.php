<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Menu do perfil da empresa (HU-04), com os itens do Figma (Co-vr-ini-cio, Ce-vr-ini-cio e Ce-vr-menu).
 */
class MenuControllerTest extends TestCase
{
    use IntegrationTestTrait;
    use LerHtmlTrait;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $usuario = (int)$conexao->getDriver()->lastInsertId();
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

    public function testInicioTemOMenuComInicioAtivo(): void
    {
        $this->get('/vr');

        $this->assertResponseOk();
        $this->assertSame(
            ['Início', 'Movimentações', 'Pagamentos', 'Faturas', 'Relatórios', 'Configurações'],
            $this->textos($this->pagina(), MenuTest::LATERAL),
        );
        $this->assertSame(['Início'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertSame(['Início'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testItensDaBarraDoPerfil(): void
    {
        $this->get('/vr');

        $this->assertSame(['Início', 'Movimentos', 'Pagamentos', 'Menu'], $this->textos($this->pagina(), MenuTest::BARRA));
    }

    public function testCabecalhoTemONomeEALogoDaEmpresaEOTrocarPerfilLevaAoOutro(): void
    {
        $this->get('/vr');

        $perfil = "//a[contains(@class,'menu-lateral__perfil')][@href='/pessoal']";
        $this->assertStringContainsString(Configure::read('identidade.empresa.nome'), $this->textos($this->pagina(), $perfil)[0]);
        $this->assertCount(1, $this->nos($this->pagina(), $perfil . "//img[contains(@src,'logo-vr.svg')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'topo__perfil')][@href='/pessoal']"));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function secoes(): array
    {
        return [
            'movimentações' => ['/vr/movimentacoes', 'Movimentações', 'Movimentos'],
            'pagamentos' => ['/vr/pagamentos', 'Pagamentos', 'Pagamentos'],
            'relatórios' => ['/vr/relatorios', 'Relatórios', 'Menu'],
        ];
    }

    #[DataProvider('secoes')]
    public function testSecaoAcendeOItemDoMenu(string $endereco, string $titulo, string $aba): void
    {
        $this->get($endereco);

        $this->assertResponseOk();
        // Desde a HU-33, nenhuma seção da empresa mostra "Em breve".
        $this->assertResponseNotContains('Em breve');
        $this->assertSame([$titulo], $this->textos($this->pagina(), '//h1'));
        $this->assertSame([$titulo], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertSame([$aba], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testFaturasJaExisteEAcendeOItemDoMenu(): void
    {
        $this->get('/vr/faturas');

        $this->assertResponseOk();
        $this->assertResponseNotContains('Em breve');
        $this->assertSame(['Faturas'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertSame(['Menu'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testLancarJaExisteEAcendeOBotao(): void
    {
        $this->get('/vr/lancar');
        $this->assertResponseOk();
        $this->assertSame(['Lançar gasto'], $this->textos($this->pagina(), '//h1'));
        $this->assertResponseNotContains('Em breve');
    }

    public function testTelaMenuListaOsDemais(): void
    {
        $this->get('/vr/menu');

        $this->assertResponseOk();
        $this->assertSame(
            ['Faturas', 'Relatórios', 'Configurações', 'Categorias'],
            $this->textos($this->pagina(), "//a[contains(concat(' ', normalize-space(@class), ' '), ' linha ')]"),
        );
        $this->assertSame(['Menu'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->session(['Auth' => null]);

        $this->get('/vr/pagamentos');

        $this->assertRedirectContains('/entrar?redirect=%2Fvr%2Fpagamentos');
    }

    public function testInicioSoComValoresDoBanco(): void
    {
        $this->get('/vr');

        // Sem lançamento, o livre é zero (HU-33): nenhum número do protótipo.
        $this->assertResponseContains('R$ 0,00');
        $this->assertResponseNotContains('5.153');
    }
}
