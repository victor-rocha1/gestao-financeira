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
use Financeiro\Test\TestCase\Service\ChecklistDeExemploTrait;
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
    use ChecklistDeExemploTrait;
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
        $this->assertSame(['Nenhum teto definido'], $this->lista("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[contains(@class,'estado-vazio')]//a[@href='/pessoal/orcamento/tetos']"));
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
        $this->assertSame(['Até 70%, tranquilo', 'De 70% a 90%, atenção', 'Acima de 90%, crítico'], $this->lista("//ul[contains(@class,'legenda')]/li/span[contains(@class,'orcamento__longo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/orcamento/tetos'][contains(.,'Definir tetos')]"));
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

        $this->assertSame(['Outros ' . self::reais(2500)], $this->lista("//section[.//h2[.='Gastos sem teto']]//*[contains(@class,'linha')][not(contains(@class,'linha__'))]"));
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

    public function testSubcategoriaComLimiteDizDeQualPrincipal(): void
    {
        $transporte = $this->categoria('Transporte');
        $gasolina = $this->categoria('Gasolina', $transporte);
        (new DefinirLimite(new Date('2027-05-14')))->definir($gasolina, ['valor' => '200,00', 'a_partir_de' => '2027-05']);
        $this->gasto($gasolina, 5000, '2027-05-03');
        $this->gasto($transporte, 1200, '2027-05-04');

        $this->get(self::ENDERECO);

        $this->assertSame(['Gasolina, em Transporte'], $this->lista("//*[contains(@class,'orcamento__nome')]"));
        $this->assertSame(['25% usado'], $this->lista("//*[contains(@class,'orcamento__porcentagem')]"));
        $this->assertSame(['Transporte ' . self::reais(6200)], $this->lista("//section[.//h2[.='Gastos sem teto']]//*[contains(@class,'linha')][not(contains(@class,'linha__'))]"));
    }

    public function testMetasDoCartaoEDosInvestimentosMesmoSemLimiteNasCategorias(): void
    {
        $this->contaDoCartao();
        $this->conexao->update('cartoes', ['meta_fatura_centavos' => 50000], ['id' => $this->cartao]);
        $this->compra($this->categoria('Mercado'), 30000, '2027-05-02');
        $investimento = $this->investimento('Casa de exemplo');
        $this->recorrencia('Casa', 'aplicacao', ['investimento_id' => $investimento, 'valor_centavos' => 60000]);
        $this->aporte($investimento, 45000, '2027-05-03');

        $this->get(self::ENDERECO);

        // A fatura já tem teto: o aviso é só das categorias.
        $this->assertSame(['Nenhum teto por categoria'], $this->lista("//*[contains(@class,'estado-vazio__titulo')]"));
        $metas = "//section[@aria-labelledby='metas-titulo']";
        $this->assertSame(
            ['Fatura de maio, Cartão de exemplo', 'Fatura de junho, Cartão de exemplo', 'Guardar em Casa'],
            $this->lista("$metas//*[contains(@class,'orcamento__nome')]"),
        );
        // Guardar é investimento: amarelo, como em todo o sistema. Verde, amarelo-escuro e vermelho são do teto.
        $this->assertCount(1, $this->nos($this->pagina(), "$metas//*[contains(@class,'medidor__valor--investimento')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$metas//*[contains(@class,'linha__icone--investimento')]"));
        $this->assertSame(
            [self::reais(20000) . ' restam', self::reais(50000) . ' restam', self::reais(15000) . ' faltam'],
            $this->lista("$metas//*[contains(@class,'orcamento__resta')]"),
        );
        $this->assertSame(
            ["/pessoal/cartoes/{$this->cartao}/faturas/2027-05", "/pessoal/cartoes/{$this->cartao}/faturas/2027-06", "/pessoal/investimentos/$investimento"],
            array_map(fn($no): string => $no->getAttribute('href'), $this->nos($this->pagina(), "$metas//a")),
        );
    }

    public function testTetoContaOQueAindaVaiCair(): void
    {
        $compras = $this->categoria('Compras');
        (new DefinirLimite(new Date('2027-05-14')))->definir($compras, ['valor' => '100,00', 'a_partir_de' => '2027-05']);
        $this->gasto($compras, 2000, '2027-05-03');
        $avulsa = fn(string $nome, int $centavos): int => $this->inserir('contas_a_pagar', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'nome' => $nome, 'categoria_id' => $compras, 'conta_id' => $this->ids['conta_inter'],
            'valor_centavos' => $centavos, 'competencia' => '2027-05-01', 'vence_em' => '2027-05-20',
        ]);
        $avulsa('Mesa', 5000);

        $this->get(self::ENDERECO);

        $aviso = "//*[contains(@class,'orcamento__previsto')]";
        $this->assertSame(['Ainda vão cair ' . self::reais(5000) . '. Deve fechar em 70% do teto.'], $this->lista("//*[contains(@class,'orcamento__item')]$aviso"));
        $this->assertCount(2, $this->nos($this->pagina(), "//*[contains(@class,'medidor__previsto')]"));

        $avulsa('Cadeira', 4500);
        $this->get(self::ENDERECO);
        $this->assertSame(['Ainda vão cair ' . self::reais(9500) . '. Vai passar ' . self::reais(1500) . ' do teto.'], $this->lista("//*[contains(@class,'orcamento__item')]$aviso"));
    }

    public function testContaFixaNaoApareceEmDefinirTetos(): void
    {
        $transporte = $this->categoria('Transporte');
        $seguro = $this->categoria('Seguro', $transporte);
        $gasolina = $this->categoria('Gasolina', $transporte);
        $onibus = $this->categoria('Ônibus', $transporte);
        $this->gasto($gasolina, 5000, '2027-05-03');
        $this->recorrencia('Seguro', 'conta_fixa', ['categoria_id' => $seguro]);
        $this->enableCsrfToken();

        $this->get(self::ENDERECO . '/tetos');

        $gaveta = "//dialog[contains(@class,'gaveta')]";
        // A principal inteira misturaria o fixo com o que varia.
        foreach ([$seguro, $transporte] as $fixa) {
            $this->assertCount(0, $this->nos($this->pagina(), "$gaveta//input[@name='tetos[$fixa]']"));
        }
        $this->assertContains('Gasolina, em Transporte Gastou ' . self::reais(5000) . ' em maio', $this->lista("$gaveta//label"));
        // A sem gasto nem teto fica recolhida.
        $this->assertCount(1, $this->nos($this->pagina(), "$gaveta//details//input[@name='tetos[$onibus]']"));
        $this->post(self::ENDERECO . '/tetos', ['tetos' => [$seguro => '10,00']]);
        $this->assertResponseCode(404);
    }

    public function testQuantoGuardarNoInvestimentoSeDefineComOsTetos(): void
    {
        $investimento = $this->investimento('Casa de exemplo');
        $guardar = $this->recorrencia('Casa', 'aplicacao', ['investimento_id' => $investimento, 'valor_centavos' => 60000]);
        $fixa = $this->recorrencia('Aluguel');
        $this->aporte($investimento, 45000, '2027-05-03');
        $campo = "//input[@name='investimentos[$guardar]']";
        $valor = fn(int $id): int => (int)$this->conexao->execute('SELECT valor_centavos FROM recorrencias WHERE id = ?', [$id])->fetchColumn(0);
        $this->enableCsrfToken();

        $this->get(self::ENDERECO . '/tetos');
        $this->assertSame('600,00', $this->nos($this->pagina(), $campo)[0]->getAttribute('value'));
        $this->assertContains('Guardar em Casa Guardou ' . self::reais(45000) . ' em maio', $this->lista('//label'));

        $this->post(self::ENDERECO . '/tetos', ['investimentos' => [$guardar => '']]);
        $this->assertSame('true', $this->nos($this->pagina(), $campo)[0]->getAttribute('aria-invalid'));
        $this->assertSame(60000, $valor($guardar));

        $this->post(self::ENDERECO . '/tetos', ['investimentos' => [$guardar => '700,00']]);
        $this->assertRedirectContains(self::ENDERECO);
        $this->assertSame(70000, $valor($guardar));

        // Só o que se guarda: a conta fixa muda no cadastro dela.
        $this->post(self::ENDERECO . '/tetos', ['investimentos' => [$fixa => '10,00']]);
        $this->assertResponseCode(404);
        $this->assertSame(10000, $valor($fixa));
    }

    public function testDefinirTetosAbrePorCimaDoOrcamento(): void
    {
        $cat = $this->comLimites();
        $this->categoria('Cinema', $cat['Lazer']);

        $this->get(self::ENDERECO . '/tetos');

        $this->assertResponseOk();
        $this->assertSame(['63% usado'], $this->lista("//*[contains(@class,'orcamento__porcentagem')]"));
        $gaveta = "//dialog[contains(@class,'gaveta')]";
        $this->assertSame(['Definir tetos'], $this->lista("$gaveta//h2"));
        $this->assertSame('190,00', $this->nos($this->pagina(), "$gaveta//input[@name='tetos[{$cat['Lazer']}]']")[0]->getAttribute('value'));
        $this->assertSame('', $this->nos($this->pagina(), "$gaveta//input[@name='tetos[{$cat['Outros']}]']")[0]->getAttribute('value'));
        // Quanto já gastou ajuda a escolher o teto; a parte sem gasto nem teto fica recolhida.
        $this->assertContains('Outros Gastou ' . self::reais(2500) . ' em maio', $this->lista("$gaveta//label"));
        $this->assertSame(['Cinema'], $this->lista("$gaveta//details//label"));
    }

    public function testSalvaTodosOsTetos(): void
    {
        $cat = $this->comLimites();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();

        $this->post(self::ENDERECO . '/tetos', ['tetos' => [$cat['Lazer'] => '250,00', $cat['Mercado'] => '', $cat['Outros'] => '50,00']]);

        $this->assertRedirectContains(self::ENDERECO);
        $this->assertFlashMessage('Tetos salvos.');
        $this->get(self::ENDERECO);
        $this->assertSame(['Lazer', 'Outros'], $this->lista("//*[contains(@class,'orcamento__nome')]"));
    }

    public function testTetoDaFaturaDoCartao(): void
    {
        $this->contaDoCartao();
        $this->compra($this->categoria('Mercado'), 30000, '2027-05-12');
        $campo = "//dialog[contains(@class,'gaveta')]//input[@name='faturas[{$this->cartao}]']";
        $this->enableCsrfToken();

        $this->get(self::ENDERECO . '/tetos');
        // O primeiro da lista, com quanto a fatura que recebe as compras de agora já tem.
        $this->assertSame('Fatura do Cartão de exemplo A de junho já tem ' . self::reais(30000), $this->lista("//dialog[contains(@class,'gaveta')]//label")[0]);
        $this->assertSame('', $this->nos($this->pagina(), $campo)[0]->getAttribute('value'));

        $this->post(self::ENDERECO . '/tetos', ['faturas' => [$this->cartao => 'dez']]);
        $this->assertSame(['dez', 'true'], [$this->nos($this->pagina(), $campo)[0]->getAttribute('value'), $this->nos($this->pagina(), $campo)[0]->getAttribute('aria-invalid')]);

        $this->post(self::ENDERECO . '/tetos', ['faturas' => [$this->cartao => '500,00']]);
        $this->assertRedirectContains(self::ENDERECO);
        $this->get(self::ENDERECO);
        $this->assertSame(['Fatura de maio, Cartão de exemplo', 'Fatura de junho, Cartão de exemplo'], $this->lista("//*[contains(@class,'orcamento__nome')]"));
        $this->assertContains(self::reais(20000) . ' restam', $this->lista("//*[contains(@class,'orcamento__resta')]"));

        $this->post(self::ENDERECO . '/tetos', ['faturas' => [999999 => '10,00']]);
        $this->assertResponseCode(404);
    }

    public function testTetoComErroVoltaComODigitadoENadaMuda(): void
    {
        $cat = $this->comLimites();
        $this->enableCsrfToken();

        $this->post(self::ENDERECO . '/tetos', ['tetos' => [$cat['Lazer'] => '0', $cat['Mercado'] => '950,00']]);

        $this->assertResponseOk();
        $campo = "//input[@name='tetos[{$cat['Lazer']}]']";
        $this->assertSame(['0', 'true'], [$this->nos($this->pagina(), $campo)[0]->getAttribute('value'), $this->nos($this->pagina(), $campo)[0]->getAttribute('aria-invalid')]);
        $this->assertSame('950,00', $this->nos($this->pagina(), "//input[@name='tetos[{$cat['Mercado']}]']")[0]->getAttribute('value'));
        $this->assertStringContainsString('Informe um valor maior que zero', $this->lista("//*[@class='campo__erro']")[0]);
        $this->assertSame(self::reais(18000) . ' de ' . self::reais(19000), $this->lista("//*[contains(@class,'orcamento__uso')]")[0]);
    }

    public function testTetoSoDasCategoriasDoPerfil(): void
    {
        $this->enableCsrfToken();

        $this->post(self::ENDERECO . '/tetos', ['tetos' => [999999 => '10,00']]);
        $this->assertResponseCode(404);
        $this->post(self::ENDERECO . '/tetos', ['tetos' => 'x']);
        $this->assertRedirectContains(self::ENDERECO);
    }
}
