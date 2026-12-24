<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\PagarFatura;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Service\FaturasDoCartao;

/**
 * Pagar uma fatura (HU-18): o pagamento tira da conta e abate da fatura (cartão +, banco −).
 * Parcial numa fatura fechada: o restante passa para a fatura seguinte e os juros informados
 * entram como gasto nela. Hoje é 14 de maio de 2027; a fatura de maio (fechou dia 8, vence dia
 * 16) tem R$ 599,10 e a de junho, R$ 82,00. Dados fictícios.
 */
class PagarFaturaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-05-14';

    private int $cartao;

    private int $contaDoCartao;

    private int $juros;

    private int $envio = 40;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->contaDoCartao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $this->cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $this->contaDoCartao,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 150000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
        $this->juros = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Juros e taxas']);
        foreach ([[18640, '2027-04-12'], [41270, '2027-05-05'], [8200, '2027-05-10']] as [$valor, $data]) {
            (new LancarCompraNoCartao($this->gravar()))->executar([
                'valor_centavos' => $valor,
                'categoria_id' => $this->ids['categoria_refeicao'],
                'cartao_id' => $this->cartao,
                'parcelas' => 1,
                'data' => new Date($data),
                'descricao' => null,
                'chave_envio' => self::chave($this->envio++),
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function gravar(): GravarLancamento
    {
        return new GravarLancamento(new Date(self::HOJE));
    }

    /**
     * @param array<string, mixed> $troca
     * @return array<string, mixed>
     */
    private function pagamento(int $centavos, array $troca = []): array
    {
        return $troca + [
            'valor_centavos' => $centavos,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date(self::HOJE),
            'juros_centavos' => 0,
            'juros_categoria_id' => null,
            'chave_envio' => self::chave($this->envio++),
        ];
    }

    private function pagar(string $mes, int $centavos, array $troca = []): array
    {
        return (new PagarFatura($this->gravar()))->executar($this->cartao, new Date($mes), $this->pagamento($centavos, $troca));
    }

    private function cartaoComConta(): Cartao
    {
        return $this->fetchTable('Financeiro.Cartoes')->get($this->cartao, contain: ['Contas']);
    }

    /**
     * Mês => [total, pago, falta, situação] de abril a julho.
     *
     * @return array<string, array{int, int, int, string}>
     */
    private function faturas(): array
    {
        $linha = (new FaturasDoCartao())->linhaDoTempo($this->cartaoComConta(), new Date('2027-05-01'), new Date(self::HOJE), 1, 2);
        $resultado = [];
        foreach ($linha as $fatura) {
            $resultado[$fatura['mes']->format('Y-m')] = [$fatura['total'], $fatura['pago'], $fatura['falta'], $fatura['situacao']];
        }

        return $resultado;
    }

    public function testPagarTudoDeixaAFaturaPagaETiraDaConta(): void
    {
        $resultado = $this->pagar('2027-05-01', 59910);

        $this->assertSame(0, $resultado['restante']);
        $this->assertSame('pagamento_fatura', $resultado['pagamento']->tipo);
        $this->assertSame(-59910, $this->saldo('inter'));
        $this->assertSame(['2027-05' => [59910, 59910, 0, 'paga']], array_intersect_key($this->faturas(), ['2027-05' => 1]));
        $this->assertSame(150000 - 8200, (new FaturasDoCartao())->limite($this->cartaoComConta(), new Date(self::HOJE))['disponivel']);
    }

    public function testPagarParteLevaORestanteEOsJurosParaAFaturaSeguinte(): void
    {
        $resultado = $this->pagar('2027-05-01', 40000, ['juros_centavos' => 1250, 'juros_categoria_id' => $this->juros]);

        $this->assertSame(19910, $resultado['restante']);
        $this->assertSame(-40000, $this->saldo('inter'));
        $this->assertSame(
            [
                '2027-04' => [0, 0, 0, 'vazia'],
                '2027-05' => [59910, 40000, 0, 'parcial'],
                '2027-06' => [8200 + 19910 + 1250, 0, 8200 + 19910 + 1250, 'aberta'],
                '2027-07' => [0, 0, 0, 'futura'],
            ],
            $this->faturas(),
        );
        $juros = $this->conexao->execute(
            'SELECT l.valor_centavos, l.competencia, x.tipo FROM linhas_lancamento l JOIN lancamentos x ON x.id = l.lancamento_id WHERE l.categoria_id = ?',
            [$this->juros],
        )->fetch('assoc');
        $this->assertSame(['1250', '2027-05-01', 'pagamento_fatura'], [(string)$juros['valor_centavos'], $juros['competencia'], $juros['tipo']]);
        $this->assertSame(1, $this->contar('lancamentos') - 3, 'Pagamento, restante e juros num lançamento só.');

        $compras = (new FaturasDoCartao())->compras($this->cartaoComConta(), new Date('2027-06-01'));
        $this->assertSame(
            [['Categoria refeicao', 8200, true], ['Restante da fatura de maio', 19910, false], ['Juros e taxas', 1250, false]],
            array_map(fn(array $compra): array => [$compra['titulo'], $compra['valor'], $compra['compra']], $compras),
        );
        $this->assertSame(150000 - 8200 - 19910 - 1250, (new FaturasDoCartao())->limite($this->cartaoComConta(), new Date(self::HOJE))['disponivel']);
    }

    public function testPagarParteDaFaturaAbertaNaoLevaNadaAdiante(): void
    {
        $resultado = $this->pagar('2027-06-01', 2000);

        $this->assertSame(0, $resultado['restante']);
        $this->assertSame([8200, 2000, 6200, 'aberta'], $this->faturas()['2027-06']);
        $this->assertSame([0, 0, 0, 'futura'], $this->faturas()['2027-07']);
    }

    public function testDuasPartesNaMesmaFaturaAberta(): void
    {
        $this->pagar('2027-06-01', 2000);
        $this->pagar('2027-06-01', 6200);

        $this->assertSame([8200, 8200, 0, 'aberta'], $this->faturas()['2027-06']);
        $this->assertSame(-8200, $this->saldo('inter'));
    }

    public function testExcluirOPagamentoDevolveTudo(): void
    {
        $resultado = $this->pagar('2027-05-01', 40000, ['juros_centavos' => 1250, 'juros_categoria_id' => $this->juros]);

        $this->gravar()->excluir($resultado['pagamento']->id, $resultado['pagamento']->versao);

        $this->assertSame(0, $this->saldo('inter'));
        $this->assertSame([59910, 0, 59910, 'fechada'], $this->faturas()['2027-05']);
        $this->assertSame([8200, 0, 8200, 'aberta'], $this->faturas()['2027-06']);
    }

    public function testRecusas(): void
    {
        $contaVr = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'cartao', 'nome' => 'Cartão da empresa']);
        $cartaoVr = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $contaVr, 'limite_centavos' => 100, 'dia_fechamento' => 1, 'dia_vencimento' => 9]);
        $casos = [
            'mais que falta' => [$this->cartao, '2027-05-01', $this->pagamento(59911)],
            'fatura futura' => [$this->cartao, '2027-07-01', $this->pagamento(100)],
            'fatura sem nada' => [$this->cartao, '2027-04-01', $this->pagamento(100)],
            'conta que não guarda dinheiro' => [$this->cartao, '2027-05-01', $this->pagamento(100, ['conta_id' => $this->ids['conta_mae']])],
            'juros sem categoria' => [$this->cartao, '2027-05-01', $this->pagamento(100, ['juros_centavos' => 10])],
            'juros no pagamento total' => [$this->cartao, '2027-05-01', $this->pagamento(59910, ['juros_centavos' => 10, 'juros_categoria_id' => $this->juros])],
            'juros em categoria de entrada' => [$this->cartao, '2027-05-01', $this->pagamento(100, ['juros_centavos' => 10, 'juros_categoria_id' => $this->ids['categoria_salario']])],
            'cartão de outro perfil' => [$cartaoVr, '2027-05-01', $this->pagamento(100)],
        ];
        $antes = $this->contar('lancamentos');
        foreach ($casos as $caso => [$cartao, $mes, $dados]) {
            try {
                (new PagarFatura($this->gravar()))->executar($cartao, new Date($mes), $dados);
                $this->fail("Aceitou: $caso");
            } catch (LancamentoRecusadoException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($antes, $this->contar('lancamentos'));
    }

    public function testCorrigirOValorRefazORestanteEOsJuros(): void
    {
        $id = $this->pagar('2027-05-01', 4000, ['juros_centavos' => 1250, 'juros_categoria_id' => $this->juros])['pagamento']->id;

        (new PagarFatura($this->gravar()))->editarValor($id, 1, 40000);

        $this->assertSame(-40000, $this->saldo('inter'));
        $faturas = $this->faturas();
        $this->assertSame([59910, 40000, 0, 'parcial'], $faturas['2027-05']);
        $this->assertSame(8200 + 19910 + 1250, $faturas['2027-06'][0]);

        // Paga por inteiro, não há restante nem juros.
        (new PagarFatura($this->gravar()))->editarValor($id, 2, 59910);
        $faturas = $this->faturas();
        $this->assertSame([59910, 59910, 0, 'paga'], $faturas['2027-05']);
        $this->assertSame(8200, $faturas['2027-06'][0]);
    }
}
