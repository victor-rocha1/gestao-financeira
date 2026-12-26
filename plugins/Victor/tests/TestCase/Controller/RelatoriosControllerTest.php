<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use App\Apoio\Formatador;
use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\MovimentarConta;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\Service\ChecklistDeExemploTrait;
use Financeiro\Test\TestCase\Service\LancamentosDeExemploTrait;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Relatório do mês em /pessoal/relatorios (HU-29; Figma: Co-relatórios e Ce-relatórios). Hoje
 * é 14 de maio de 2027. Valores fictícios.
 */
class RelatoriosControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use ChecklistDeExemploTrait;
    use LancamentosDeExemploTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/relatorios';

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

    private function bloco(string $titulo): string
    {
        return "//section[.//h2[.='$titulo']]";
    }

    /**
     * @return array<string, int>
     */
    private function comMovimento(): array
    {
        $cat = ['Mercado' => $this->categoria('Mercado'), 'Lazer' => $this->categoria('Lazer', null, 'rosa')];
        $this->receita(450000, '2027-04-05');
        $this->gasto($cat['Mercado'], 80600, '2027-04-03');
        $this->receita(450000, '2027-05-05');
        $this->gasto($cat['Mercado'], 15000, '2027-05-03');
        $this->compra($cat['Lazer'], 18000, '2027-05-02');

        return $cat;
    }

    public function testMesSemMovimentacaoMostraOEstadoVazio(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Relatórios'], $this->lista('//h1'));
        $this->assertSame(['Nenhuma movimentação em maio'], $this->lista("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertSame(['Relatórios'], $this->lista(MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertResponseNotContains('Em breve');
    }

    public function testAbasDoMesEDoAno(): void
    {
        $this->get(self::ENDERECO);

        $this->assertSame(['Maio', 'Ano todo'], $this->lista("//nav[contains(@class,'abas')]/a"));
        $this->assertSame(['Maio'], $this->lista("//nav[contains(@class,'abas')]/a[@aria-current='page']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//nav[contains(@class,'abas')]/a[@href='/pessoal/relatorios/ano?ano=2027']"));
    }

    public function testSobrouDinheiroComGraficoEFrase(): void
    {
        $this->comMovimento();

        $this->get(self::ENDERECO);

        $bloco = $this->bloco('Sobrou dinheiro no fim do mês?');
        $this->assertSame(['jan', 'fev', 'mar', 'abr', 'mai'], $this->lista("$bloco//*[contains(@class,'colunas__nome')]"));
        $this->assertSame(['Sim, nos dois meses. O menor resultado foi em abril, com ' . self::reais(369400) . '.'], $this->lista("$bloco//p[contains(@class,'relatorio__frase')]"));
    }

    public function testComoPaguei(): void
    {
        $this->comMovimento();

        $this->get(self::ENDERECO);

        $bloco = $this->bloco('Como paguei os gastos de maio?');
        $this->assertSame(['Direto da conta', 'Crédito no Cartão de exemplo'], $this->lista("$bloco//dt"));
        $this->assertSame([self::reais(15000), self::reais(18000)], $this->lista("$bloco//dd"));
        $this->assertCount(1, $this->nos($this->pagina(), "$bloco//span[@class='barra-dividida']"));
    }

    public function testParaOndeFoiComOMesAnteriorELink(): void
    {
        $cat = $this->comMovimento();

        $this->get(self::ENDERECO);

        $bloco = $this->bloco('Para onde foi o dinheiro?');
        $this->assertSame(['Lazer ' . self::reais(18000), 'Mercado ' . self::reais(15000)], $this->lista("$bloco//*[contains(@class,'relatorio__cabeca')]"));
        $this->assertSame(['Abril: ' . self::reais(0), 'Abril: ' . self::reais(80600)], $this->lista("$bloco//*[contains(@class,'relatorio__anterior')]"));
        $this->assertSame(
            '/pessoal/movimentacoes?categoria=' . $cat['Lazer'] . '&periodo=2027-05',
            $this->nos($this->pagina(), "$bloco//a")[0]->getAttribute('href'),
        );
        $this->assertCount(1, $this->nos($this->pagina(), "$bloco//*[contains(@class,'medidor__valor--rosa')]"));
    }

    public function testAjusteSeparado(): void
    {
        $this->comMovimento();
        (new MovimentarConta($this->gravar()))->ajustar([
            'conta_id' => $this->ids['conta_inter'],
            'saldo_centavos' => 0,
            'motivo' => 'Diferença do banco',
            'descricao' => null,
            'data' => new Date('2027-05-12'),
            'chave_envio' => self::chave(998),
        ]);
        $saldo = $this->saldo('inter');

        $this->get(self::ENDERECO);

        $this->assertSame(0, $saldo);
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'relatorio__ajuste')][contains(., 'Ajuste de saldo:')][contains(., 'Não conta como receita nem despesa.')]"));
    }

    public function testAnoTodo(): void
    {
        $cat = $this->comMovimento();

        $this->get(self::ENDERECO . '/ano?ano=2027');

        $this->assertResponseOk();
        $this->assertSame(['Ano de 2027, só os seus gastos'], $this->lista("//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Ano todo'], $this->lista("//nav[contains(@class,'abas')]/a[@aria-current='page']"));
        $bloco = $this->bloco('Entrou e saiu em 2027');
        $this->assertSame(['Receitas', 'Despesas', 'Sobrou'], $this->lista("$bloco//dt"));
        $this->assertSame([self::reais(900000), self::reais(113600), self::reais(786400)], $this->lista("$bloco//dd"));
        $this->assertSame(['jan', 'fev', 'mar', 'abr', 'mai'], $this->lista("$bloco//*[contains(@class,'colunas__nome')]"));
        $this->assertSame(['A sobra é receitas menos despesas. Não é o saldo da conta. Compra no cartão conta no mês em que foi feita, e a parcela no mês dela.', 'Maio ainda não terminou.'], $this->lista("$bloco//p[contains(@class,'relatorio__ajuste')]"));
        $categorias = $this->bloco('Para onde foi o dinheiro no ano?');
        $this->assertSame(['Mercado 84% ' . self::reais(95600), 'Lazer 16% ' . self::reais(18000)], $this->lista("$categorias//*[contains(@class,'relatorio__cabeca')]"));
        $this->assertSame('/pessoal/movimentacoes?categoria=' . $cat['Mercado'] . '&periodo=2027', $this->nos($this->pagina(), "$categorias//a")[0]->getAttribute('href'));
    }

    public function testInvestimentosAparecemSeparadosNoMesENoAno(): void
    {
        $this->comMovimento();
        $this->aporte($this->investimento(), 20000, '2027-05-04');
        $investido = "//*[contains(@class,'relatorio__investimento')]//*[contains(@class,'relatorio__cabeca')]";

        $this->get(self::ENDERECO);
        $bloco = $this->bloco('Para onde foi o dinheiro?');
        $this->assertSame(['Reserva de exemplo ' . self::reais(20000)], $this->lista($bloco . $investido));
        $this->assertSame(['Despesas ' . self::reais(33000), 'Investimentos ' . self::reais(20000)], $this->lista("$bloco//*[contains(@class,'relatorio__grupo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$bloco//*[contains(@class,'medidor__valor--investimento')]"));

        $this->get(self::ENDERECO . '/ano?ano=2027');
        $bloco = $this->bloco('Entrou e saiu em 2027');
        $this->assertSame(['Receitas', 'Despesas', 'Investido', 'Sobrou'], $this->lista("$bloco//dt"));
        foreach (['Receitas' => 'entrada', 'Despesas' => 'saida', 'Investido' => 'aplicacao'] as $rotulo => $cor) {
            $this->assertCount(1, $this->lista("$bloco//div[dt='$rotulo']/dd[contains(@class,'valor--$cor')]"), $rotulo);
        }
        $this->assertSame(self::reais(766400), $this->lista("$bloco//dd")[3]);
        $this->assertSame(['Reserva de exemplo 15% ' . self::reais(20000)], $this->lista($this->bloco('Para onde foi o dinheiro no ano?') . $investido));
    }

    public function testAnoSemMovimentacaoEAnoInvalido(): void
    {
        $this->get(self::ENDERECO . '/ano');
        $this->assertResponseOk();
        $this->assertSame(['Nenhuma movimentação em 2027'], $this->lista("//*[contains(@class,'estado-vazio__titulo')]"));

        $this->get(self::ENDERECO . '/ano?ano=1999');
        $this->assertSame(['Ano de 2027, só os seus gastos'], $this->lista("//*[contains(@class,'topo__subtitulo')]"));
        $this->get(self::ENDERECO . '/ano?ano[]=x');
        $this->assertResponseOk();
    }

    public function testAnoQuePassouContinuaNaLista(): void
    {
        Chronos::setTestNow(new Chronos('2028-02-10 10:00:00', 'America/Sao_Paulo'));

        $this->get(self::ENDERECO . '/ano?ano=2027');

        $this->assertSame(['Ano de 2027, só os seus gastos'], $this->lista("//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Ano de 2027', 'Ano de 2028'], $this->lista("//select[@name='ano']/option"));
    }

    public function testPrimeiroMesDoSistemaNaoComparaComOAnterior(): void
    {
        $this->gasto($this->categoria('Mercado'), 15000, '2027-01-10');

        $this->get(self::ENDERECO . '?mes=2027-01');

        $bloco = $this->bloco('Para onde foi o dinheiro?');
        $this->assertSame(['Mercado ' . self::reais(15000)], $this->lista("$bloco//*[contains(@class,'relatorio__cabeca')]"));
        $this->assertSame([], $this->lista("$bloco//*[contains(@class,'relatorio__anterior')]"));
    }

    public function testMesSoComAjusteNaoDeixaFraseVazia(): void
    {
        (new MovimentarConta($this->gravar()))->ajustar([
            'conta_id' => $this->ids['conta_inter'],
            'saldo_centavos' => 5000,
            'motivo' => 'Diferença do banco',
            'descricao' => null,
            'data' => new Date('2027-05-12'),
            'chave_envio' => self::chave(997),
        ]);

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'relatorio__ajuste')]"));
        $this->assertCount(0, $this->nos($this->pagina(), "//p[contains(@class,'relatorio__frase')][normalize-space(.)='']"));
    }

    public function testOutroMes(): void
    {
        $this->comMovimento();

        $this->get(self::ENDERECO . '?mes=2027-04');

        $this->assertSame(['Abril de 2027, só os seus gastos'], $this->lista("//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Abril', 'Ano todo'], $this->lista("//nav[contains(@class,'abas')]/a"));
        $this->assertSame(['Como paguei os gastos de abril?'], $this->lista("//h2[starts-with(.,'Como paguei')]"));
        $this->get(self::ENDERECO . '?mes[]=x');
        $this->assertResponseOk();
    }

    public function testSobrouExplicaQueNaoEOSaldoDaConta(): void
    {
        $this->receita(100000, '2027-05-05');

        $this->get('/pessoal/relatorios');

        $this->assertStringContainsString('A sobra é receitas menos despesas. Não é o saldo da conta.', $this->pagina());
    }
}
