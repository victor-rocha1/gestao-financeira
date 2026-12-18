<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Menu do perfil Pessoal (HU-04), com os itens do Figma (Co-dashboard, Ce-dashboard e Ce-menu).
 */
class MenuControllerTest extends TestCase
{
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const LATERAL = ['Início', 'Movimentações', 'Cartões', 'Contas a pagar', 'Contas bancárias',
        'Investimentos', 'Orçamento', 'Relatórios', 'Configurações'];

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $usuario = (int)$conexao->getDriver()->lastInsertId();
        $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'pessoal']);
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
        $this->get('/pessoal');

        $this->assertResponseOk();
        $this->assertSame(self::LATERAL, $this->textos($this->pagina(), MenuTest::LATERAL));
        $this->assertSame(['Início'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertSame(['Início'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testItensDaBarraDoPerfil(): void
    {
        $this->get('/pessoal');

        $this->assertSame(['Início', 'Movimentos', 'Cartões', 'Menu'], $this->textos($this->pagina(), MenuTest::BARRA));
    }

    public function testCabecalhoTemOPerfilEOTrocarPerfilLevaAoOutro(): void
    {
        $this->get('/pessoal');

        $perfil = $this->textos($this->pagina(), "//a[contains(@class,'menu-lateral__perfil')][@href='/vr']");
        $this->assertCount(1, $perfil);
        $this->assertStringContainsString(Configure::read('identidade.pessoal.nome'), $perfil[0]);
        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'topo__perfil')][@href='/vr']"));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function secoes(): array
    {
        return [
            'movimentações' => ['/pessoal/movimentacoes', 'Movimentações', 'Movimentos'],
            'cartões' => ['/pessoal/cartoes', 'Cartões', 'Cartões'],
            'contas a pagar' => ['/pessoal/contas-a-pagar', 'Contas a pagar', 'Menu'],
            'contas bancárias' => ['/pessoal/contas-bancarias', 'Contas bancárias', 'Menu'],
            'investimentos' => ['/pessoal/investimentos', 'Investimentos', 'Menu'],
            'orçamento' => ['/pessoal/orcamento', 'Orçamento', 'Menu'],
            'relatórios' => ['/pessoal/relatorios', 'Relatórios', 'Menu'],
            'configurações' => ['/pessoal/configuracoes', 'Configurações', 'Menu'],
        ];
    }

    #[DataProvider('secoes')]
    public function testSecaoFuturaMostraEmBreve(string $endereco, string $titulo, string $aba): void
    {
        $this->get($endereco);

        $this->assertResponseOk();
        $this->assertSame([$titulo], $this->textos($this->pagina(), '//h1'));
        $this->assertResponseContains('Em breve');
        $this->assertSame([$titulo], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertSame([$aba], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testCategoriasELancarTambemMostramEmBreve(): void
    {
        $this->get('/pessoal/categorias');
        $this->assertResponseOk();
        $this->assertSame(['Categorias'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Menu'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));

        $this->get('/pessoal/lancar');
        $this->assertResponseOk();
        $this->assertSame(['Lançar'], $this->textos($this->pagina(), '//h1'));
        $this->assertResponseContains('Em breve');
    }

    public function testTelaMenuListaOsDemais(): void
    {
        $this->get('/pessoal/menu');

        $this->assertResponseOk();
        $this->assertSame(['Menu'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(
            ['Contas a pagar', 'Contas bancárias', 'Investimentos', 'Orçamento', 'Relatórios', 'Configurações', 'Categorias'],
            $this->textos($this->pagina(), "//a[contains(@class,'lista-menu__linha')]"),
        );
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/contas-bancarias']/span[contains(@class,'lista-menu__icone--petroleo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/investimentos']/span[contains(@class,'lista-menu__icone--sucesso')]"));
        $this->assertSame(['Menu'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testLancarDoMenuLevaAoLancar(): void
    {
        $this->get('/pessoal');

        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'barra__lancar')][@href='/pessoal/lancar']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'topo__lancar')]/a[@href='/pessoal/lancar']"));
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->session(['Auth' => null]);

        $this->get('/pessoal/cartoes');

        $this->assertRedirectContains('/entrar?redirect=%2Fpessoal%2Fcartoes');
    }

    public function testInicioSemValores(): void
    {
        $this->get('/pessoal');

        $this->assertResponseNotContains('R$');
    }
}
