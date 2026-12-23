<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarConta;
use Financeiro\Service\SaldosDasContas;

/**
 * Movimentar conta (HU-10): depois de cada operação, o saldo das duas pontas, a parte da mãe e
 * o total. Valores fictícios.
 */
class MovimentarContaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private MovimentarConta $movimentar;

    private int $envio = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->movimentar = new MovimentarConta(new GravarLancamento(new Date('2027-05-14'), $this->ids['usuario']));
        // Ponto de partida: R$ 1.000,00 seus no Inter e R$ 300,00 da mãe no Bradesco.
        $this->movimentar->entrada($this->base(100000, ['conta_id' => $this->ids['conta_inter'], 'categoria_id' => $this->ids['categoria_salario']]));
        $this->movimentar->entrada($this->base(30000, ['conta_id' => $this->ids['conta_bradesco'], 'pessoa_id' => $this->ids['conta_mae']]));
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function base(int $centavos, array $dados): array
    {
        return $dados + [
            'valor_centavos' => $centavos,
            'data' => new Date('2027-05-14'),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
            'pessoa_id' => null,
            'categoria_id' => null,
        ];
    }

    /**
     * @return array{total: int, daPessoa: int, seu: int}
     */
    private function topo(): array
    {
        $resumo = (new SaldosDasContas())->resumo();

        return ['total' => $resumo['total'], 'daPessoa' => $resumo['daPessoa'], 'seu' => $resumo['seu']];
    }

    private function categoria(string $nome): int
    {
        return (int)$this->conexao->execute(
            'SELECT COALESCE(SUM(valor_centavos), 0) FROM linhas_lancamento WHERE categoria_id = ?',
            [$this->ids["categoria_$nome"]],
        )->fetchColumn(0);
    }

    private function tipo(int $id): string
    {
        return (string)$this->conexao->execute('SELECT tipo FROM lancamentos WHERE id = ?', [$id])->fetchColumn(0);
    }

    public function testEntradaSuaEReceitaEADaMaeNao(): void
    {
        $this->assertSame(100000, $this->saldo('inter'));
        $this->assertSame(30000, $this->saldo('bradesco'));
        $this->assertSame(['total' => 130000, 'daPessoa' => 30000, 'seu' => 100000], $this->topo());
        $this->assertSame(-100000, $this->categoria('salario'));
    }

    public function testTransferirTiraDeUmaEPoeNaOutra(): void
    {
        $lancamento = $this->movimentar->transferir($this->base(50000, [
            'origem_id' => $this->ids['conta_inter'],
            'destino_id' => $this->ids['conta_carteira'],
        ]));

        $this->assertSame('transferencia', $this->tipo($lancamento->id));
        $this->assertSame(50000, $this->saldo('inter'));
        $this->assertSame(50000, $this->saldo('carteira'));
        $this->assertSame(['total' => 130000, 'daPessoa' => 30000, 'seu' => 100000], $this->topo());
        $this->assertSame(-100000, $this->categoria('salario') + $this->categoria('refeicao'));
    }

    public function testTransferirParaAMesmaContaERecusado(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->movimentar->transferir($this->base(100, [
            'origem_id' => $this->ids['conta_inter'],
            'destino_id' => $this->ids['conta_inter'],
        ]));
    }

    public function testRetiradaDaMaeEntregueAEla(): void
    {
        $lancamento = $this->movimentar->retirada($this->base(10000, [
            'conta_id' => $this->ids['conta_bradesco'],
            'destino_id' => $this->ids['conta_mae'],
            'pessoa_id' => $this->ids['conta_mae'],
        ]));

        $this->assertSame('movimento_terceiro', $this->tipo($lancamento->id));
        $this->assertSame(20000, $this->saldo('bradesco'));
        $this->assertSame(['total' => 120000, 'daPessoa' => 20000, 'seu' => 100000], $this->topo());
    }

    public function testRetiradaDaMaeParaACarteiraContinuaDela(): void
    {
        $this->movimentar->retirada($this->base(10000, [
            'conta_id' => $this->ids['conta_bradesco'],
            'destino_id' => $this->ids['conta_carteira'],
            'pessoa_id' => $this->ids['conta_mae'],
        ]));

        $this->assertSame(20000, $this->saldo('bradesco'));
        $this->assertSame(10000, $this->saldo('carteira'));
        $this->assertSame(['total' => 130000, 'daPessoa' => 30000, 'seu' => 100000], $this->topo());
        $contas = array_column(array_map(
            fn(array $item): array => ['id' => $item['conta']->id, 'daPessoa' => $item['daPessoa']],
            (new SaldosDasContas())->resumo()['contas'],
        ), 'daPessoa', 'id');
        $this->assertSame(20000, $contas[$this->ids['conta_bradesco']]);
        $this->assertSame(10000, $contas[$this->ids['conta_carteira']]);
    }

    public function testRetiradaSuaParaACarteiraETransferencia(): void
    {
        $lancamento = $this->movimentar->retirada($this->base(5000, [
            'conta_id' => $this->ids['conta_inter'],
            'destino_id' => $this->ids['conta_carteira'],
        ]));

        $this->assertSame('transferencia', $this->tipo($lancamento->id));
        $this->assertSame(95000, $this->saldo('inter'));
        $this->assertSame(5000, $this->saldo('carteira'));
        $this->assertSame(['total' => 130000, 'daPessoa' => 30000, 'seu' => 100000], $this->topo());
    }

    public function testRetiradaSuaEntregueAMaeERecusada(): void
    {
        try {
            $this->movimentar->retirada($this->base(5000, [
                'conta_id' => $this->ids['conta_inter'],
                'destino_id' => $this->ids['conta_mae'],
            ]));
            $this->fail('Gravou dinheiro seu entregue à mãe.');
        } catch (LancamentoRecusadoException $erro) {
            $this->assertStringContainsString('Lançar', $erro->getMessage());
        }
        $this->assertSame(100000, $this->saldo('inter'));
    }

    public function testRetiradaMaiorQueODisponivelERecusada(): void
    {
        // A mãe tem R$ 300,00 no Bradesco; o seu, ali, é zero.
        foreach ([[30001, $this->ids['conta_mae']], [1, null]] as [$valor, $pessoa]) {
            try {
                $this->movimentar->retirada($this->base($valor, [
                    'conta_id' => $this->ids['conta_bradesco'],
                    'destino_id' => $this->ids['conta_carteira'],
                    'pessoa_id' => $pessoa,
                ]));
                $this->fail("Retirou $valor além do disponível.");
            } catch (LancamentoRecusadoException $erro) {
                $this->assertStringContainsString('disponível', $erro->getMessage());
            }
        }
        $this->assertSame(30000, $this->saldo('bradesco'));
    }

    public function testAjustarViraMovimentacaoComODiferenca(): void
    {
        $lancamento = $this->movimentar->ajustar([
            'conta_id' => $this->ids['conta_inter'],
            'saldo_centavos' => 100340,
            'motivo' => 'Rendimento da conta',
            'descricao' => 'Maio',
            'data' => new Date('2027-05-14'),
            'chave_envio' => self::chave(50),
        ]);

        $this->assertSame('ajuste', $this->tipo($lancamento->id));
        $this->assertSame('Rendimento da conta: Maio', $lancamento->descricao);
        $this->assertSame(340, $lancamento->valor_total_centavos);
        $this->assertSame(100340, $this->saldo('inter'));
        $this->assertSame(-340, $this->categoria('ajuste'));
        // Nunca sobrescreve: o lançamento da entrada continua lá.
        $this->assertSame(3, $this->contar('lancamentos'));

        $this->movimentar->ajustar([
            'conta_id' => $this->ids['conta_inter'],
            'saldo_centavos' => 90000,
            'motivo' => 'Tarifa do banco',
            'descricao' => null,
            'data' => new Date('2027-05-14'),
            'chave_envio' => self::chave(51),
        ]);
        $this->assertSame(90000, $this->saldo('inter'));
    }

    public function testAjusteSemDiferencaERecusado(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->movimentar->ajustar([
            'conta_id' => $this->ids['conta_inter'],
            'saldo_centavos' => 100000,
            'motivo' => 'Outro motivo',
            'descricao' => null,
            'data' => new Date('2027-05-14'),
            'chave_envio' => self::chave(50),
        ]);
    }

    public function testAjusteCriaACategoriaQuandoFalta(): void
    {
        $this->conexao->delete('categorias', ['id' => $this->ids['categoria_ajuste']]);

        $this->movimentar->ajustar([
            'conta_id' => $this->ids['conta_carteira'],
            'saldo_centavos' => 500,
            'motivo' => 'Lançamento esquecido',
            'descricao' => null,
            'data' => new Date('2027-05-14'),
            'chave_envio' => self::chave(50),
        ]);

        $nome = $this->conexao->execute("SELECT nome FROM categorias WHERE grupo = 'ajuste'")->fetchColumn(0);
        $this->assertSame('Ajuste de saldo', $nome);
        $this->assertSame(500, $this->saldo('carteira'));
    }

    /**
     * HU-36 (A2): editar a transferência troca a conta de destino e o valor; o destino antigo
     * recebe o valor de volta.
     */
    public function testEditarTransferenciaTrocaAContaEDevolveAAntiga(): void
    {
        $transferencia = $this->movimentar->transferir($this->base(20000, [
            'origem_id' => $this->ids['conta_inter'],
            'destino_id' => $this->ids['conta_bradesco'],
        ]));

        $editada = $this->movimentar->editar($transferencia->id, 1, 'transferir', [
            'valor_centavos' => 25000,
            'origem_id' => $this->ids['conta_inter'],
            'destino_id' => $this->ids['conta_carteira'],
            'data' => new Date('2027-05-13'),
            'descricao' => 'Saque',
        ]);

        $this->assertSame($transferencia->id, $editada->id);
        $this->assertSame(2, $editada->versao);
        $this->assertSame(75000, $this->saldo('inter'));
        $this->assertSame(30000, $this->saldo('bradesco'));
        $this->assertSame(25000, $this->saldo('carteira'));
        $this->assertSame('2027-05-13', $editada->data->format('Y-m-d'));
        $this->assertSame(3, $this->contar('lancamentos'));
    }

    /**
     * A retirada editada vai até o disponível contando sem ela: a mãe tinha R$ 300,00 no Bradesco.
     */
    public function testEditarRetiradaContaODisponivelSemEla(): void
    {
        $retirada = $this->movimentar->retirada($this->base(10000, [
            'conta_id' => $this->ids['conta_bradesco'],
            'destino_id' => $this->ids['conta_mae'],
            'pessoa_id' => $this->ids['conta_mae'],
        ]));
        $dados = [
            'conta_id' => $this->ids['conta_bradesco'],
            'destino_id' => $this->ids['conta_mae'],
            'pessoa_id' => $this->ids['conta_mae'],
            'data' => new Date('2027-05-14'),
            'descricao' => null,
        ];

        try {
            $this->movimentar->editar($retirada->id, 1, 'retirada', ['valor_centavos' => 30001] + $dados);
            $this->fail('Devia ser recusado.');
        } catch (LancamentoRecusadoException $recusado) {
            $this->assertSame('Maior que o disponível: R$ 300,00 dela nesta conta.', $recusado->getMessage());
        }
        // Recusado, nada mudou: a retirada continua com R$ 100,00 e à vista nos cálculos.
        $this->assertSame(20000, $this->saldo('bradesco'));
        $this->assertSame(1, (int)$this->conexao->execute('SELECT versao FROM lancamentos WHERE id = ? AND deleted_at IS NULL', [$retirada->id])->fetchColumn(0));

        $this->movimentar->editar($retirada->id, 1, 'retirada', ['valor_centavos' => 30000] + $dados);
        $this->assertSame(0, $this->saldo('bradesco'));
    }

    /**
     * A entrada que era sua passa a ser da mãe: deixa de ser receita.
     */
    public function testEditarEntradaDeMinhaParaDaMae(): void
    {
        $entrada = $this->movimentar->entrada($this->base(5000, ['conta_id' => $this->ids['conta_inter'], 'categoria_id' => $this->ids['categoria_salario']]));

        $this->movimentar->editar($entrada->id, 1, 'entrada', [
            'valor_centavos' => 5000,
            'conta_id' => $this->ids['conta_inter'],
            'categoria_id' => null,
            'pessoa_id' => $this->ids['conta_mae'],
            'data' => new Date('2027-05-14'),
            'descricao' => null,
        ]);

        $this->assertSame('movimento_terceiro', $this->tipo($entrada->id));
        $this->assertSame(-100000, $this->categoria('salario'));
        $this->assertSame(['total' => 135000, 'daPessoa' => 35000, 'seu' => 100000], $this->topo());
    }

    /**
     * O ajuste editado refaz a diferença com o saldo do banco, contando sem ele.
     */
    public function testEditarAjusteRefazADiferenca(): void
    {
        $ajuste = $this->movimentar->ajustar([
            'conta_id' => $this->ids['conta_inter'],
            'saldo_centavos' => 110000,
            'motivo' => 'Rendimento da conta',
            'descricao' => null,
            'data' => new Date('2027-05-14'),
            'chave_envio' => self::chave(60),
        ]);

        $editado = $this->movimentar->editar($ajuste->id, 1, 'ajustar', [
            'conta_id' => $this->ids['conta_inter'],
            'saldo_centavos' => 115000,
            'motivo' => 'Rendimento da conta de maio',
            'descricao' => null,
            'data' => new Date('2027-05-14'),
        ]);

        $this->assertSame(15000, $editado->valor_total_centavos);
        $this->assertSame('Rendimento da conta de maio', $editado->descricao);
        $this->assertSame(115000, $this->saldo('inter'));
        $this->assertSame(-15000, $this->categoria('ajuste'));
    }

    public function testEditarComOperacaoDesconhecidaERecusado(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->movimentar->editar(1, 1, 'gastar', []);
    }
}
