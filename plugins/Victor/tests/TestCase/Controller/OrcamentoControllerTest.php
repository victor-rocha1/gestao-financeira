<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use App\Apoio\Formatador;
use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\DefinirLimite;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\Service\LancamentosDeExemploTrait;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Orçamento em /pessoal/orcamento (HU-28; Figma: Co-orçamento e Ce-orçamento). Hoje é 14 de
 * maio de 2027. Valores fictícios.
 */
class OrcamentoControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LancamentosDeExemploTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/orcamento';

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        Chronos::setTestNow($this->antes);
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    /**
     * @return list<string>
     */
    private function lista(string $xpath): array
    {
        return array_map(
            fn($no): string => str_replace("\u{a0}", ' ', trim((string)preg_replace('/\s+/u', ' ', $no->textContent))),
            $this->nos($this->pagina(), $xpath),
        );
    }

    private static function reais(int $centavos): string
    {
        return str_replace("\u{a0}", ' ', Formatador::formatarMoeda($centavos));
    }

    /**
     * Lazer 180 de 190 (95%) e Mercado 509,10 de 900 (57%); Outros gastou 25 sem limite.
     *
     * @return array<string, int>
     */
    private function comLimites(): array
    {
        $cat = ['Lazer' => $this->categoria('Lazer', null, 'rosa'), 'Mercado' => $this->categoria('Mercado'), 'Outros' => $this->categoria('Outros', null, 'cinza')];
        $definir = new DefinirLimite(new Date('2027-05-14'));
        $definir->definir($cat['Lazer'], ['valor' => '190,00', 'a_partir_de' => '2027-05']);
        $definir->definir($cat['Mercado'], ['valor' => '900,00', 'a_partir_de' => '2027-05']);
        $this->gasto($cat['Lazer'], 18000, '2027-05-03');
        $this->compra($cat['Mercado'], 50910, '2027-05-02');
        $this->gasto($cat['Outros'], 2500, '2027-05-06');

        return $cat;
    }

    public function testSemLimiteConvidaADefinir(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Orçamento'], $this->lista('//h1'));
        $this->assertSame(['Nenhum limite definido'], $this->lista("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[contains(@class,'estado-vazio')]//a[@href='/pessoal/categorias']"));
        $this->assertSame(['Orçamento'], $this->lista(MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertResponseNotContains('Em breve');
    }

    public function testTopoComOTotalUsadoEOQueResta(): void
    {
        $this->comLimites();

        $this->get(self::ENDERECO);

        $this->assertSame(['Maio de 2027, só os seus gastos'], $this->lista("//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['63% usado'], $this->lista("//*[contains(@class,'orcamento__porcentagem')]"));
        $this->assertSame(
            [self::reais(68910) . ' de ' . self::reais(109000) . '. Restam ' . self::reais(40090) . '.'],
            $this->lista("//*[contains(@class,'orcamento__resumo')]"),
        );
        $this->assertSame(['Tranquilo'], $this->lista("//*[contains(@class,'orcamento__total')]//*[contains(@class,'faixa')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'medidor--grande')]//*[contains(@class,'medidor__valor--tranquilo')]"));
        $this->assertSame(['Até 70%, tranquilo', 'De 70% a 90%, atenção', 'Acima de 90%, crítico'], $this->lista("//*[contains(@class,'orcamento__legenda')]/li/span[contains(@class,'orcamento__longo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/categorias'][contains(.,'Categorias e limites')]"));
    }

    public function testCadaCategoriaDaMaisUsadaComFaixaERestam(): void
    {
        $cat = $this->comLimites();

        $this->get(self::ENDERECO);

        $itens = "//*[contains(@class,'orcamento__item')]";
        $this->assertSame(['Lazer', 'Mercado'], $this->lista("$itens//*[contains(@class,'orcamento__nome')]"));
        $this->assertSame(
            [self::reais(18000) . ' de ' . self::reais(19000), self::reais(50910) . ' de ' . self::reais(90000)],
            $this->lista("$itens//*[contains(@class,'orcamento__uso')]"),
        );
        $this->assertSame(['95%, crítico', '57%, tranquilo'], $this->lista("$itens//*[contains(@class,'faixa')]"));
        $this->assertSame([self::reais(1000) . ' restam', self::reais(39090) . ' restam'], $this->lista("$itens//*[contains(@class,'orcamento__resta')]"));
        $this->assertSame(
            ['/pessoal/movimentacoes?categoria=' . $cat['Lazer'] . '&periodo=2027-05', '/pessoal/movimentacoes?categoria=' . $cat['Mercado'] . '&periodo=2027-05'],
            array_map(fn($no): string => $no->getAttribute('href'), $this->nos($this->pagina(), "//a[contains(@class,'orcamento__item')]")),
        );
    }

    public function testPassouDoLimite(): void
    {
        $cat = $this->comLimites();
        $this->gasto($cat['Lazer'], 3000, '2027-05-10');

        $this->get(self::ENDERECO);

        $this->assertSame(self::reais(2000) . ' passou', $this->lista("//*[contains(@class,'orcamento__resta')]")[0]);
    }

    public function testGastoSemLimiteSeparado(): void
    {
        $this->comLimites();

        $this->get(self::ENDERECO);

        $this->assertSame(['Outros ' . self::reais(2500)], $this->lista("//section[.//h2[.='Gastos sem limite']]//*[contains(@class,'linha')][not(contains(@class,'linha__'))]"));
    }

    public function testOutroMesPeloFiltro(): void
    {
        $this->comLimites();

        $this->get(self::ENDERECO . '?mes=2027-04');

        $this->assertSame(['Abril de 2027, só os seus gastos'], $this->lista("//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame('selected', $this->nos($this->pagina(), "//select[@name='mes']/option[@value='2027-04']")[0]->getAttribute('selected'));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[contains(@class,'estado-vazio')]"));

        $this->get(self::ENDERECO . '?mes=2030-01');
        $this->assertSame(['Maio de 2027, só os seus gastos'], $this->lista("//*[contains(@class,'topo__subtitulo')]"));
        $this->get(self::ENDERECO . '?mes[]=x');
        $this->assertResponseOk();
    }
}
