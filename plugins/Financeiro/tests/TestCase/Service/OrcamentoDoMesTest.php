<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\DefinirLimite;
use Financeiro\Enum\FaixaDoOrcamento;
use Financeiro\Service\OrcamentoDoMes;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * O orçamento do mês (HU-28): o total só das categorias com limite, cada categoria da mais
 * usada para a menos, as faixas e as que gastaram sem limite. Valores fictícios.
 */
class OrcamentoDoMesTest extends TestCase
{
    use DadosDoPerfilTrait;
    use LancamentosDeExemploTrait;
    use ChecklistDeExemploTrait;

    /**
     * @var array<string, int>
     */
    private array $cat = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        foreach (['Lazer', 'Mercado', 'Estudos', 'Doações', 'Outros'] as $nome) {
            $this->cat[$nome] = $this->categoria($nome);
        }
        $definir = new DefinirLimite(new Date('2027-05-14'));
        foreach (['Lazer' => '190,00', 'Mercado' => '900,00', 'Estudos' => '450,00', 'Doações' => '150,00'] as $nome => $valor) {
            $definir->definir($this->cat[$nome], ['valor' => $valor, 'a_partir_de' => '2027-05']);
        }
        $this->gasto($this->cat['Lazer'], 18000, '2027-05-03');
        $this->gasto($this->cat['Mercado'], 50910, '2027-05-04');
        $this->compra($this->cat['Estudos'], 36000, '2027-05-02');
        $this->gasto($this->cat['Outros'], 2500, '2027-05-06');
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function ler(string $mes = '2027-05-01'): array
    {
        return (new OrcamentoDoMes(new Date('2027-05-14')))->ler(new Date($mes));
    }

    public function testTotalSoDasCategoriasComLimite(): void
    {
        $total = $this->ler()['total'];

        $this->assertSame(104910, $total['gasto']);
        $this->assertSame(169000, $total['limite']);
        $this->assertSame(64090, $total['resta']);
        $this->assertSame(62, $total['porcentagem']);
        $this->assertSame(FaixaDoOrcamento::Tranquilo, $total['faixa']);
    }

    public function testCategoriasDaMaisUsadaParaAMenos(): void
    {
        $itens = $this->ler()['itens'];

        $this->assertSame(['Lazer', 'Estudos', 'Mercado', 'Doações'], array_map(fn(array $item): string => $item['categoria']->nome, $itens));
        $this->assertSame([95, 80, 57, 0], array_column($itens, 'porcentagem'));
        $this->assertSame([1000, 9000, 39090, 15000], array_column($itens, 'resta'));
        $this->assertSame(
            [FaixaDoOrcamento::Critico, FaixaDoOrcamento::Atencao, FaixaDoOrcamento::Tranquilo, FaixaDoOrcamento::Tranquilo],
            array_column($itens, 'faixa'),
        );
    }

    public function testGastoSemLimiteFicaForaDoTotal(): void
    {
        $orcamento = $this->ler();

        $this->assertSame(['Outros'], array_map(fn(array $item): string => $item['categoria']->nome, $orcamento['semLimite']));
        $this->assertSame([2500], array_column($orcamento['semLimite'], 'gasto'));
    }

    public function testPassouDoLimite(): void
    {
        $this->gasto($this->cat['Lazer'], 3000, '2027-05-10');

        $lazer = $this->ler()['itens'][0];

        $this->assertSame(-2000, $lazer['resta']);
        $this->assertSame(111, $lazer['porcentagem']);
        $this->assertSame(FaixaDoOrcamento::Critico, $lazer['faixa']);
    }

    public function testEstornoMaiorQueOGastoNaoDaPorcentagemNegativa(): void
    {
        $this->estorno($this->cat['Doações'], 15000, '2027-05-10');

        $doacoes = $this->ler()['itens'][3];

        $this->assertSame(-15000, $doacoes['gasto']);
        $this->assertSame(30000, $doacoes['resta']);
        $this->assertSame(0, $doacoes['porcentagem']);
    }

    public function testMesSemLimiteNaoTemTotal(): void
    {
        $abril = $this->ler('2027-04-01');

        $this->assertNull($abril['total']);
        $this->assertSame([], $abril['itens']);
    }

    public function testArquivadaSemGastoSai(): void
    {
        $this->conexao->update('categorias', ['arquivada_em' => '2027-05-10 10:00:00'], ['id' => $this->cat['Doações']]);

        $this->assertSame(['Lazer', 'Estudos', 'Mercado'], array_map(fn(array $item): string => $item['categoria']->nome, $this->ler()['itens']));
    }

    private function limitar(int $categoria, string $valor): void
    {
        (new DefinirLimite(new Date('2027-05-14')))->definir($categoria, ['valor' => $valor, 'a_partir_de' => '2027-05']);
    }

    public function testSubcategoriaComLimiteProprio(): void
    {
        $transporte = $this->categoria('Transporte');
        $gasolina = $this->categoria('Gasolina', $transporte);
        $this->limitar($gasolina, '200,00');
        $this->gasto($gasolina, 5000, '2027-05-07');
        $this->gasto($transporte, 1500, '2027-05-08');

        $orcamento = $this->ler();
        $item = array_values(array_filter($orcamento['itens'], fn(array $um): bool => $um['categoria']->id === $gasolina))[0];

        $this->assertSame([5000, 20000, 25, 'Transporte', false], [$item['gasto'], $item['limite'], $item['porcentagem'], $item['principal'], $item['jaContada']]);
        $this->assertSame([104910 + 5000, 169000 + 20000], [$orcamento['total']['gasto'], $orcamento['total']['limite']]);
        // O resto da principal continua sem limite, sem repetir o da subcategoria.
        $this->assertSame(
            [['Outros', 2500, []], ['Transporte', 1500, ['Gasolina']]],
            array_map(fn(array $um): array => [$um['categoria']->nome, $um['gasto'], $um['menos']], $orcamento['semLimite']),
        );
    }

    public function testSubcategoriaDentroDeUmaPrincipalComLimiteNaoSomaDuasVezes(): void
    {
        $cinema = $this->categoria('Cinema', $this->cat['Lazer']);
        $this->limitar($cinema, '50,00');
        $this->gasto($cinema, 1000, '2027-05-07');

        $orcamento = $this->ler();
        $porNome = array_column(array_map(fn(array $um): array => ['nome' => $um['categoria']->nome] + $um, $orcamento['itens']), null, 'nome');

        $this->assertSame([1000, true], [$porNome['Cinema']['gasto'], $porNome['Cinema']['jaContada']]);
        $this->assertSame(19000, $porNome['Lazer']['gasto']);
        $this->assertSame([104910 + 1000, 169000], [$orcamento['total']['gasto'], $orcamento['total']['limite']]);
    }

    public function testMetasDaFaturaEDoQueGuardar(): void
    {
        $this->contaDoCartao();
        $this->compra($this->cat['Mercado'], 30000, '2027-04-10');
        $this->compra($this->cat['Mercado'], 4000, '2027-05-10');
        $this->conexao->update('cartoes', ['meta_fatura_centavos' => 50000], ['id' => $this->cartao]);
        $investimento = $this->investimento('Casa de exemplo');
        $this->recorrencia('Casa', 'aplicacao', ['investimento_id' => $investimento, 'valor_centavos' => 60000]);
        $this->aporte($investimento, 45000, '2027-05-03');

        $metas = (new OrcamentoDoMes(new Date('2027-05-14')))->metas(new Date('2027-05-01'));

        // A compra de 36.000 do setUp, em 2 de maio, também está na fatura de maio.
        $this->assertSame(
            [['fatura', '2027-05', 66000, 50000, 132], ['fatura', '2027-06', 4000, 50000, 8], ['guardar', '2027-05', 45000, 60000, 75]],
            array_map(fn(array $meta): array => [$meta['tipo'], $meta['mes']->format('Y-m'), $meta['gasto'], $meta['limite'], $meta['porcentagem']], $metas),
        );
        $this->assertSame([], (new OrcamentoDoMes(new Date('2027-05-14')))->metas(new Date('2026-12-01')));
    }

    public function testSemMetaNaoMostraOCartao(): void
    {
        $this->assertSame([], (new OrcamentoDoMes(new Date('2027-05-14')))->metas(new Date('2027-05-01')));
    }

    public function testOQueAindaVaiCairNaCategoriaENaPrincipalDela(): void
    {
        $assinaturas = $this->categoria('Assinaturas', $this->cat['Lazer']);
        $this->recorrencia('Musica', 'assinatura', ['categoria_id' => $assinaturas, 'valor_centavos' => 2000, 'dia_vencimento' => 20, 'inicia_em' => '2027-05-01']);
        // Mais que o dobro do gasto do setUp em Lazer, senão ele contaria como o pagamento dela.
        $this->recorrencia('Clube', 'conta_fixa', ['categoria_id' => $this->cat['Lazer'], 'valor_centavos' => 50000, 'dia_vencimento' => 25, 'inicia_em' => '2027-05-01']);
        $servico = new OrcamentoDoMes(new Date('2027-05-14'));

        $previstos = $servico->previstos(new Date('2027-05-01'));

        $this->assertSame([2000, 52000], [$previstos[$assinaturas], $previstos[$this->cat['Lazer']]]);
        // Só o mês de hoje tem o que cair.
        $this->assertSame([], $servico->previstos(new Date('2027-04-01')));
    }

    public function testComoOTetoVaiFechar(): void
    {
        $item = ['gasto' => 18000, 'limite' => 20000];

        $this->assertSame([95, 1000], [OrcamentoDoMes::fechamento($item, 1000)['porcentagem'], OrcamentoDoMes::fechamento($item, 1000)['resta']]);
        $this->assertSame(-3000, OrcamentoDoMes::fechamento($item, 5000)['resta']);
    }

    public function testContaFixaEAssinaturaNaoTemTetoNemContamComoGastoSemTeto(): void
    {
        $transporte = $this->categoria('Transporte');
        $seguro = $this->categoria('Seguro', $transporte);
        $gasolina = $this->categoria('Gasolina', $transporte);
        $this->limitar($seguro, '300,00');
        $this->limitar($transporte, '900,00');
        $this->limitar($gasolina, '200,00');
        $this->gasto($seguro, 25000, '2027-05-05');
        $this->gasto($gasolina, 5000, '2027-05-07');
        $this->gasto($transporte, 1500, '2027-05-08');
        $this->recorrencia('Seguro', 'conta_fixa', ['categoria_id' => $seguro, 'valor_centavos' => 25000, 'inicia_em' => '2027-05-01']);

        $orcamento = $this->ler();

        // O teto da parte fixa e o da principal que a contém deixam de valer; o da gasolina fica.
        $nomes = array_map(fn(array $um): string => $um['categoria']->nome, $orcamento['itens']);
        $this->assertContains('Gasolina', $nomes);
        $this->assertNotContains('Seguro', $nomes);
        $this->assertNotContains('Transporte', $nomes);
        $sem = array_column(array_map(fn(array $um): array => ['nome' => $um['categoria']->nome] + $um, $orcamento['semLimite']), null, 'nome');
        $this->assertSame([1500, ['Gasolina', 'Seguro']], [$sem['Transporte']['gasto'], $sem['Transporte']['menos']]);
        // Antes de a conta fixa começar, os tetos valiam.
        $this->conexao->update('orcamentos', ['a_partir_de' => '2027-04-01'], ['categoria_id' => $seguro]);
        $abril = array_map(fn(array $um): string => $um['categoria']->nome, $this->ler('2027-04-01')['itens']);
        $this->assertSame(['Seguro'], $abril);
    }
}
