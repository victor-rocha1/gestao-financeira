<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\DefinirLimite;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Categorias em /pessoal (HU-08): gastos com subcategorias, entradas separadas, a mesma cor e
 * ícone em toda tela, e o cadastro das subcategorias. Dados fictícios.
 */
class CategoriasControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/categorias';

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $pessoal = $this->ids['perfil_pessoal'];
        $this->conexao->update('categorias', ['nome' => 'Restaurantes', 'icone' => 'fork-knife', 'cor' => 'rosa'], ['id' => $this->ids['categoria_refeicao']]);
        $this->ids['sub_lanche'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['categoria_refeicao'], 'nome' => 'Lanches', 'ordem' => 0]);
        $this->ids['sub_acai'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['categoria_refeicao'], 'nome' => 'Açaí e doces', 'ordem' => 1]);
        $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'objetivo', 'nome' => 'Viagens']);
        $this->ids['categoria_vr'] = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_vr'], 'grupo' => 'gasto', 'nome' => 'Categoria da empresa']);
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    /**
     * @return array<string, mixed>
     */
    private function linha(int $id): array
    {
        return $this->conexao->execute('SELECT * FROM categorias WHERE id = ?', [$id])->fetch('assoc') ?: [];
    }

    private function bloco(string $titulo): string
    {
        $nos = $this->nos($this->pagina(), "//section[contains(@class,'secao')][.//h2[normalize-space(.)='$titulo']]");
        $this->assertCount(1, $nos, "Bloco $titulo");

        return (string)$nos[0]->ownerDocument?->saveHTML($nos[0]);
    }

    public function testItemAcesoNoMenu(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Categorias'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Cada gasto tem um lugar só'], $this->textos($this->pagina(), "//p[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Menu'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
        // Figma: no computador, Categorias fica debaixo do Orçamento.
        $this->assertSame(['Orçamento'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
    }

    public function testListaGastosEEntradasSeparados(): void
    {
        $this->get(self::ENDERECO);

        $gastos = $this->bloco('Gastos e teto por mês');
        $this->assertSame(['Restaurantes'], $this->textos($gastos, "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Lanches, Açaí e doces'], $this->textos($gastos, "//*[contains(@class,'linha__descricao')]"));
        $this->assertCount(1, $this->nos($gastos, "//a[@href='/pessoal/categorias/{$this->ids['categoria_refeicao']}']"));

        $entradas = $this->bloco('Entradas');
        $this->assertSame(['Categoria salario'], $this->textos($entradas, "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Usadas em Movimentar conta, Entrada.'], $this->textos($entradas, "//p[contains(@class,'secao__descricao')]"));
        $this->assertStringNotContainsString('Restaurantes', $entradas);
    }

    public function testMesmaCorEIconeNaListaENaEdicao(): void
    {
        $this->get(self::ENDERECO);
        $this->assertCount(1, $this->nos($this->bloco('Gastos e teto por mês'), "//span[contains(@class,'linha__icone--rosa')]//i[contains(@class,'ph-fork-knife')]"));

        // A subcategoria mostra a cor e o ícone da principal.
        $this->get(self::ENDERECO . '/' . $this->ids['sub_lanche']);
        $this->assertCount(1, $this->nos($this->pagina(), "//span[contains(@class,'linha__icone--rosa')]//i[contains(@class,'ph-fork-knife')]"));
    }

    public function testSemObjetivos(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseNotContains('Viagens');
        $this->assertResponseNotContains('Objetivos');
    }

    public function testDefineOLimiteEMostraNaLista(): void
    {
        $endereco = self::ENDERECO . '/' . $this->ids['categoria_refeicao'];
        $lista = fn(): array => $this->textos($this->bloco('Gastos e teto por mês'), "//*[contains(@class,'linha__valor') or contains(@class,'linha__complemento')]");
        $this->get(self::ENDERECO);
        $this->assertSame(['Sem teto'], $lista());
        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'topo__voltar')][@href='/pessoal/orcamento']"));

        $this->get($endereco);
        $bloco = $this->bloco('Teto por mês');
        $this->assertCount(12, $this->nos($bloco, "//select[@name='a_partir_de']/option"));
        $mes = $this->nos($bloco, "//select[@name='a_partir_de']/option")[0]->getAttribute('value');

        $this->post("$endereco/limite", ['valor' => '900,00', 'a_partir_de' => $mes]);
        $this->assertRedirect($endereco);
        $this->assertFlashMessage('Teto salvo.');

        // Os meses começam em 2027: antes disso, a lista mostra o limite do primeiro mês.
        $this->get(self::ENDERECO);
        $this->assertSame([str_replace("\u{a0}", ' ', Formatador::formatarMoeda(90000))], $lista());
        $this->get($endereco);
        $this->assertSame('900,00', $this->nos($this->pagina(), "//input[@name='valor']")[0]->getAttribute('value'));
    }

    public function testMostraAMudancaJaMarcada(): void
    {
        $endereco = self::ENDERECO . '/' . $this->ids['categoria_refeicao'];
        $meses = DefinirLimite::meses(Date::today());
        $this->post("$endereco/limite", ['valor' => '900,00', 'a_partir_de' => array_keys($meses)[2]]);

        $this->get($endereco);

        $this->assertSame(
            ['A partir de ' . mb_strtolower(array_values($meses)[2]) . ' ' . str_replace("\u{a0}", ' ', Formatador::formatarMoeda(90000))],
            array_map(fn(string $texto): string => (string)preg_replace('/\s+/u', ' ', $texto), $this->textos($this->bloco('Teto por mês'), "//div[@class='linha']")),
        );
    }

    public function testLimiteInvalidoVoltaComOErroEODigitado(): void
    {
        $endereco = self::ENDERECO . '/' . $this->ids['categoria_refeicao'];

        $this->post("$endereco/limite", ['valor' => '0', 'a_partir_de' => array_key_first(DefinirLimite::meses(Date::today()))]);

        $this->assertResponseOk();
        $this->assertSame(['Informe um valor maior que zero ou deixe vazio para ficar sem teto.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame('0', $this->nos($this->pagina(), "//input[@name='valor']")[0]->getAttribute('value'));
        $this->assertSame('Restaurantes', $this->nos($this->pagina(), "//input[@name='nome'][not(@id='nova-subcategoria')]")[0]->getAttribute('value'));
    }

    public function testTipoDeEntradaNaoTemLimite(): void
    {
        $this->get(self::ENDERECO . '/' . $this->ids['categoria_salario']);
        $this->assertSame([], $this->nos($this->pagina(), "//*[@name='a_partir_de']"));
        $this->post(self::ENDERECO . '/' . $this->ids['categoria_salario'] . '/limite', ['valor' => '10', 'a_partir_de' => '2027-05']);
        $this->assertResponseCode(404);
        $this->assertSame(0, $this->contar('orcamentos'));
    }

    public function testSubcategoriaDeGastoTemLimiteProprio(): void
    {
        $endereco = self::ENDERECO . '/' . $this->ids['sub_lanche'];
        $this->get($endereco);
        $this->assertCount(1, $this->nos($this->pagina(), "//*[@name='a_partir_de']"));
        $this->assertSame([], $this->nos($this->pagina(), "//*[@id='nova-subcategoria']"));

        $this->post("$endereco/limite", ['valor' => '80,00', 'a_partir_de' => DefinirLimite::primeiroMes(Date::today())->format('Y-m')]);

        $this->assertRedirect($endereco);
        $this->assertSame(1, $this->contar('orcamentos'));
        // Na lista, ao lado do nome dela; na principal, à direita da linha.
        $this->get(self::ENDERECO);
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'linha__descricao')][contains(.,'Lanches (até') and contains(.,'80,00)')]"));
        $this->get(self::ENDERECO . '/' . $this->ids['categoria_refeicao']);
        $this->assertCount(1, $this->nos($this->bloco('Subcategorias'), "//*[contains(@class,'linha__valor')][contains(.,'80,00')]"));
    }

    public function testCriaSubcategoria(): void
    {
        $endereco = self::ENDERECO . '/' . $this->ids['categoria_refeicao'];
        $this->get($endereco);
        $this->assertSame(['Restaurantes'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Lanches', 'Açaí e doces'], $this->textos($this->bloco('Subcategorias'), "//*[contains(@class,'linha__titulo')]"));

        $this->post($endereco . '/subcategorias', ['nome' => 'Jantar', 'grupo' => 'entrada']);

        $this->assertRedirect($endereco);
        $this->assertFlashMessage('Subcategoria criada.');
        $nova = $this->conexao->execute("SELECT * FROM categorias WHERE nome = 'Jantar'")->fetch('assoc');
        $this->assertSame(['gasto', (string)$this->ids['categoria_refeicao']], [$nova['grupo'], (string)$nova['categoria_pai_id']]);
    }

    public function testSubcategoriaRepetidaAvisa(): void
    {
        $endereco = self::ENDERECO . '/' . $this->ids['categoria_refeicao'];

        $this->post($endereco . '/subcategorias', ['nome' => 'Lanches']);

        $this->assertRedirect($endereco);
        $this->assertFlashMessage('Já existe uma categoria com esse nome aqui.');
    }

    public function testEntradaNaoTemSubcategorias(): void
    {
        $this->get(self::ENDERECO . '/' . $this->ids['categoria_salario']);

        $this->assertResponseOk();
        $this->assertSame([], $this->nos($this->pagina(), "//h2[.='Subcategorias']"));
        $this->assertSame([], $this->nos($this->pagina(), "//input[@name='nome'][@id='nova-subcategoria']"));
    }

    public function testRenomeiaComErroNaTela(): void
    {
        $endereco = self::ENDERECO . '/' . $this->ids['sub_lanche'];

        $this->post($endereco, ['nome' => '']);
        $this->assertResponseOk();
        $this->assertSame(['Dê um nome para a categoria.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));

        $this->post($endereco, ['nome' => 'Lanchinhos']);
        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Categoria salva.');
        $this->assertSame('Lanchinhos', $this->linha($this->ids['sub_lanche'])['nome']);
    }

    public function testArquivarEReativar(): void
    {
        $this->post(self::ENDERECO . "/{$this->ids['sub_acai']}/arquivar");
        $this->assertRedirect(self::ENDERECO);
        $this->assertNotNull($this->linha($this->ids['sub_acai'])['arquivada_em']);

        $this->get(self::ENDERECO);
        $this->assertSame(['Lanches'], $this->textos($this->bloco('Gastos e teto por mês'), "//*[contains(@class,'linha__descricao')]"));
        $this->assertCount(1, $this->nos($this->bloco('Arquivadas'), "//a[@href='/pessoal/categorias/{$this->ids['sub_acai']}']"));

        $this->post(self::ENDERECO . "/{$this->ids['sub_acai']}/reativar");
        $this->assertRedirect(self::ENDERECO);
        $this->assertNull($this->linha($this->ids['sub_acai'])['arquivada_em']);
    }

    public function testApagaSemLancamento(): void
    {
        $this->post(self::ENDERECO . "/{$this->ids['sub_acai']}/apagar");

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Categoria apagada.');
        $this->assertSame([], $this->linha($this->ids['sub_acai']));
    }

    public function testApagarComLancamentoAvisa(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new GravarLancamento(new Date('2027-01-15')))->criar([
            'chave_envio' => self::chave(9),
            'tipo' => 'gasto',
            'data' => '2027-01-10',
            'valor_total_centavos' => 100,
            'linhas' => [
                ['categoria_id' => $this->ids['sub_lanche'], 'valor_centavos' => 100, 'competencia' => '2027-01-01'],
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -100],
            ],
        ]);

        $this->post(self::ENDERECO . "/{$this->ids['sub_lanche']}/apagar");

        $this->assertRedirect(self::ENDERECO . '/' . $this->ids['sub_lanche']);
        $this->assertFlashMessage('Esta categoria tem lançamentos ou subcategorias: arquive em vez de apagar.');
        $this->assertNotSame([], $this->linha($this->ids['sub_lanche']));
    }

    public function testCategoriaDaVrDa404(): void
    {
        $this->get(self::ENDERECO . '/' . $this->ids['categoria_vr']);
        $this->assertResponseCode(404);

        foreach (['subcategorias', 'limite', 'arquivar', 'apagar'] as $acao) {
            $this->post(self::ENDERECO . "/{$this->ids['categoria_vr']}/$acao", ['nome' => 'Invasora']);
            $this->assertResponseCode(404, $acao);
        }
        $this->assertNotSame([], $this->linha($this->ids['categoria_vr']));
        $this->assertSame(0, (int)$this->conexao->execute("SELECT COUNT(*) FROM categorias WHERE nome = 'Invasora'")->fetchColumn(0));
    }

    public function testAcoesSoPorPost(): void
    {
        foreach (['subcategorias', 'limite', 'arquivar', 'reativar', 'apagar'] as $acao) {
            $this->get(self::ENDERECO . "/{$this->ids['sub_acai']}/$acao");
            $this->assertResponseCode(404, $acao);
        }
        $this->assertNotSame([], $this->linha($this->ids['sub_acai']));
    }

    public function testEscapaONome(): void
    {
        $this->conexao->update('categorias', ['nome' => '<b>Doce</b>'], ['id' => $this->ids['sub_acai']]);

        $this->get(self::ENDERECO);

        $this->assertResponseNotContains('<b>Doce</b>');
        $this->assertResponseContains('&lt;b&gt;Doce&lt;/b&gt;');
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->session(['Auth' => null]);

        $this->get(self::ENDERECO);

        $this->assertRedirectContains('/entrar');
    }
}
