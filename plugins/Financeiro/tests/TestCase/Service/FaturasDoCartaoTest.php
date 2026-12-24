<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarAbertura;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Faturas de um cartão: a prévia de "Como ficam as faturas" no Lançar (HU-16), a linha do
 * tempo, as compras de cada fatura, o limite e o ano (HU-17). Cartão de exemplo: fecha dia 8,
 * vence dia 16. Dados fictícios.
 */
class FaturasDoCartaoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private int $cartao;

    private int $envio = 60;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $this->cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'limite_centavos' => 900000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function comprar(int $centavos, int $parcelas, string $data, ?string $descricao = null, ?int $categoria = null): int
    {
        return (new LancarCompraNoCartao(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $categoria ?? $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => $parcelas,
            'data' => new Date($data),
            'descricao' => $descricao,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    public function testPreviaSomaAParcelaAoQueAFaturaJaTem(): void
    {
        $this->comprar(31890, 1, '2027-05-10');
        $this->comprar(156000, 2, '2027-05-10');

        $previa = (new FaturasDoCartao())->previa($this->cartao, new Date('2027-05-14'), 120000, 10);

        $this->assertCount(10, $previa['faturas']);
        $this->assertSame(
            ['mes' => '2027-06-01', 'vence_em' => '2027-06-16', 'atual' => 109890, 'depois' => 121890],
            $this->texto($previa['faturas'][0]),
        );
        $this->assertSame(
            ['mes' => '2027-07-01', 'vence_em' => '2027-07-16', 'atual' => 78000, 'depois' => 90000],
            $this->texto($previa['faturas'][1]),
        );
        $this->assertSame(['mes' => '2028-03-01', 'vence_em' => '2028-03-16', 'atual' => 0, 'depois' => 12000], $this->texto($previa['faturas'][9]));
    }

    public function testCompraExcluidaNaoConta(): void
    {
        $id = $this->comprar(5000, 1, '2027-05-10');
        $this->conexao->update('lancamentos', ['deleted_at' => '2027-05-12 10:00:00'], ['id' => $id]);

        $previa = (new FaturasDoCartao())->previa($this->cartao, new Date('2027-05-14'), 10000, 3);

        $this->assertSame([0, 0, 0], array_column($previa['faturas'], 'atual'));
        $this->assertSame([3334, 3333, 3333], array_column($previa['faturas'], 'depois'));
    }

    public function testCartaoDeOutroPerfilNaoTemPrevia(): void
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'cartao', 'nome' => 'Cartão da empresa']);
        $cartaoVr = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $conta, 'limite_centavos' => 100, 'dia_fechamento' => 1, 'dia_vencimento' => 9]);

        $this->assertNull((new FaturasDoCartao())->previa($cartaoVr, new Date('2027-05-14'), 10000, 1));
    }

    /**
     * @param array<string, mixed> $fatura
     * @return array<string, mixed>
     */
    private function texto(array $fatura): array
    {
        return [
            'mes' => $fatura['mes']->format('Y-m-d'),
            'vence_em' => $fatura['vence_em']->format('Y-m-d'),
            'atual' => $fatura['atual'],
            'depois' => $fatura['depois'],
        ];
    }

    /**
     * Cenário de 14 de maio: compra em 6x de R$ 100,00 em 20 de janeiro (faturas de fevereiro a
     * julho), livros em 12 de abril (maio), mercado em 5 de maio (maio) e lanche em 10 de maio
     * (junho). A fatura de março foi paga.
     *
     * @return array<string, int>
     */
    private function cenario(): array
    {
        $mercado = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Mercado', 'icone' => 'shopping-cart', 'cor' => 'verde']);
        $ids = [
            'parcelada' => $this->comprar(60000, 6, '2027-01-20', 'Geladeira'),
            'livros' => $this->comprar(18640, 1, '2027-04-12'),
            'mercado' => $this->comprar(41270, 1, '2027-05-05', 'Compra do mês', $mercado),
            'lanche' => $this->comprar(8200, 1, '2027-05-10'),
        ];
        $marco = (int)$this->conexao->execute('SELECT id FROM faturas WHERE mes = ?', ['2027-03-01'])->fetchColumn(0);
        $contaDoCartao = (int)$this->conexao->execute('SELECT conta_id FROM cartoes WHERE id = ?', [$this->cartao])->fetchColumn(0);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'pagamento_fatura',
            'data' => '2027-03-15',
            'descricao' => null,
            'valor_total_centavos' => 10000,
            'linhas' => [
                ['conta_id' => $contaDoCartao, 'valor_centavos' => 10000, 'fatura_id' => $marco],
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -10000],
            ],
        ]);

        return $ids;
    }

    private function cartaoComConta(): Cartao
    {
        return $this->fetchTable('Financeiro.Cartoes')->get($this->cartao, contain: ['Contas']);
    }

    public function testLinhaDoTempoComTotalPagoESituacao(): void
    {
        $this->cenario();

        $linha = (new FaturasDoCartao())->linhaDoTempo($this->cartaoComConta(), new Date('2027-05-01'), new Date('2027-05-14'));

        $this->assertSame(
            [
                ['2027-03-01', 10000, 10000, 'paga'],
                ['2027-04-01', 10000, 0, 'atrasada'],
                ['2027-05-01', 10000 + 18640 + 41270, 0, 'fechada'],
                ['2027-06-01', 10000 + 8200, 0, 'aberta'],
                ['2027-07-01', 10000, 0, 'futura'],
            ],
            array_map(fn(array $fatura): array => [$fatura['mes']->format('Y-m-d'), $fatura['total'], $fatura['pago'], $fatura['situacao']], $linha),
        );
        $this->assertSame(['2027-05-08', '2027-05-16'], [$linha[2]['fecha_em']->format('Y-m-d'), $linha[2]['vence_em']->format('Y-m-d')]);
    }

    public function testFaturaAbertaEOTotalInformado(): void
    {
        $this->cenario();
        $this->conexao->update('faturas', ['total_informado_centavos' => 70000], ['mes' => '2027-05-01']);
        $servico = new FaturasDoCartao();

        $this->assertSame('2027-06-01', $servico->faturaAberta($this->cartaoComConta(), new Date('2027-05-14'))->format('Y-m-d'));
        $this->assertSame('2027-05-01', $servico->faturaAberta($this->cartaoComConta(), new Date('2027-05-07'))->format('Y-m-d'));
        $linha = $servico->linhaDoTempo($this->cartaoComConta(), new Date('2027-05-01'), new Date('2027-05-14'), 0, 1);
        $this->assertSame([70000, null], array_column($linha, 'informado'));
    }

    public function testMesSemFaturaAparecePeloCiclo(): void
    {
        $linha = (new FaturasDoCartao())->linhaDoTempo($this->cartaoComConta(), new Date('2027-09-01'), new Date('2027-05-14'), 1, 0);

        $this->assertSame(
            [['2027-08-01', 0, 'futura', null], ['2027-09-01', 0, 'futura', null]],
            array_map(fn(array $fatura): array => [$fatura['mes']->format('Y-m-d'), $fatura['total'], $fatura['situacao'], $fatura['id']], $linha),
        );
        $passada = (new FaturasDoCartao())->linhaDoTempo($this->cartaoComConta(), new Date('2027-02-01'), new Date('2027-05-14'), 0, 0);
        $this->assertSame('vazia', $passada[0]['situacao']);
    }

    public function testComprasDaFaturaComParcela(): void
    {
        $ids = $this->cenario();

        $compras = (new FaturasDoCartao())->compras($this->cartaoComConta(), new Date('2027-05-01'));

        $this->assertSame(
            [
                [$ids['mercado'], 'Mercado', '5 de maio. Compra do mês', 41270, 'shopping-cart', 'verde', true],
                [$ids['livros'], 'Categoria refeicao', '12 de abril', 18640, null, 'cinza', true],
                [$ids['parcelada'], 'Categoria refeicao', 'Parcela 4 de 6. Geladeira', 10000, null, 'cinza', true],
            ],
            array_map(fn(array $compra): array => [$compra['id'], $compra['titulo'], $compra['detalhe'], $compra['valor'], $compra['icone'], $compra['cor'], $compra['compra']], $compras),
        );
    }

    public function testOQueVeioDaAberturaDizDeOndeE(): void
    {
        (new GravarAbertura(new GravarLancamento(new Date('2027-01-05'))))->cartoes([$this->cartaoComConta()->id => ['aberta' => 30000]]);

        $compras = (new FaturasDoCartao())->compras($this->cartaoComConta(), new Date('2027-01-01'));

        $this->assertSame([['Compras antes do sistema', 'Informado na Abertura', 30000]], array_map(fn(array $compra): array => [$compra['titulo'], $compra['detalhe'], $compra['valor']], $compras));
    }

    public function testParcelasDaCompraComAsTravadas(): void
    {
        $id = $this->comprar(60000, 6, '2027-01-20', 'Geladeira');

        $compra = (new FaturasDoCartao())->parcelasDaCompra($id, new Date('2027-05-14'));

        $this->assertSame($id, $compra['lancamento']->id);
        $this->assertSame($this->cartao, $compra['cartao']->id);
        $this->assertSame($this->ids['categoria_refeicao'], $compra['categoria_id']);
        $this->assertSame(4, $compra['travadas']);
        $this->assertSame(40000, $compra['valor_travado']);
        $this->assertSame(
            [[1, '2027-02-01', 10000, true], [2, '2027-03-01', 10000, true], [3, '2027-04-01', 10000, true], [4, '2027-05-01', 10000, true], [5, '2027-06-01', 10000, false], [6, '2027-07-01', 10000, false]],
            array_map(fn(array $parcela): array => [$parcela['numero'], $parcela['mes']->format('Y-m-d'), $parcela['valor'], $parcela['travada']], $compra['parcelas']),
        );
    }

    public function testParcelasDaCompraSoDeCompraNoCartao(): void
    {
        $gasto = (new GravarLancamento(new Date('2027-05-14')))->criar($this->despesa(5000, 'inter', 70));
        $avista = $this->comprar(5000, 1, '2027-05-14');
        $servico = new FaturasDoCartao();

        $this->assertNull($servico->parcelasDaCompra($gasto->id, new Date('2027-05-14')));
        $this->assertNull($servico->parcelasDaCompra(999999, new Date('2027-05-14')));
        $this->assertSame([[1, '2027-06-01', 5000, false]], array_map(
            fn(array $parcela): array => [$parcela['numero'], $parcela['mes']->format('Y-m-d'), $parcela['valor'], $parcela['travada']],
            $servico->parcelasDaCompra($avista, new Date('2027-05-14'))['parcelas'],
        ));
    }

    public function testComprasDoMesPorCategoria(): void
    {
        $this->cenario();

        $mes = (new FaturasDoCartao())->porCategoria($this->cartaoComConta(), new Date('2027-05-01'));

        $this->assertSame(41270 + 8200 + 10000, $mes['total']);
        $this->assertSame(
            [['Mercado', 41270], ['Categoria refeicao', 18200]],
            array_map(fn(array $categoria): array => [$categoria['nome'], $categoria['total']], $mes['categorias']),
        );
    }

    public function testLimiteSeparaAsFechadasAAbertaEAsProximas(): void
    {
        $this->cenario();
        $this->conexao->update('cartoes', ['limite_centavos' => 200000], ['id' => $this->cartao]);

        $limite = (new FaturasDoCartao())->limite($this->cartaoComConta(), new Date('2027-05-14'));

        $this->assertSame(
            ['limite' => 200000, 'fechadas' => 10000 + 10000 + 69910, 'aberta' => 18200, 'proximas' => 10000, 'disponivel' => 200000 - 10000 - 10000 - 69910 - 28200],
            $limite,
        );
    }

    public function testFaturasDoAno(): void
    {
        $this->cenario();

        $ano = (new FaturasDoCartao())->doAno($this->cartaoComConta(), new Date('2027-05-14'));

        // Até a fatura aberta, a que recebe as compras de hoje.
        $this->assertSame([1 => 0, 2 => 10000, 3 => 10000, 4 => 10000, 5 => 69910, 6 => 18200], $ano);
    }

    public function testFaturasDoAnoParamEmDezembro(): void
    {
        $this->cenario();

        $ano = (new FaturasDoCartao())->doAno($this->cartaoComConta(), new Date('2027-12-20'));

        $this->assertSame(range(1, 12), array_keys($ano));
    }
}
