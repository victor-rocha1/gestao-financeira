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
}
