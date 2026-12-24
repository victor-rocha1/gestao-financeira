<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Cake\Utility\Text;
use Financeiro\Action\EditarCompraNoCartao;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarAbertura;
use Financeiro\Action\GravarLancamento;
use Financeiro\Service\PosicaoDeAbertura;

/**
 * Abertura completa (HU-32): cartões (passo 3), parcelas em andamento (4), investimentos (5),
 * contas fixas (6) e a trava (7). Dados fictícios.
 */
class GravarAberturaCompletaTest extends TestCase
{
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $pessoal = $this->ids['perfil_pessoal'];
        // Fecha 28 e vence 5: em 31/12/2026 a fatura de janeiro (fechou 28/12, vence 5/1) está
        // fechada e em aberto, e a de fevereiro é a aberta.
        $this->ids['conta_cartao'] = $this->inserir('contas', ['perfil_id' => $pessoal, 'tipo' => 'cartao', 'nome' => 'Cartão A']);
        $this->ids['cartao'] = $this->inserir('cartoes', [
            'perfil_id' => $pessoal, 'conta_id' => $this->ids['conta_cartao'], 'limite_centavos' => 1000000,
            'dia_fechamento' => 28, 'dia_vencimento' => 5,
        ]);
        // Fecha 8 e vence 16: em 31/12 a de dezembro já venceu; a aberta é a de janeiro.
        $this->ids['conta_cartao_b'] = $this->inserir('contas', ['perfil_id' => $pessoal, 'tipo' => 'cartao', 'nome' => 'Cartão B']);
        $this->ids['cartao_b'] = $this->inserir('cartoes', [
            'perfil_id' => $pessoal, 'conta_id' => $this->ids['conta_cartao_b'], 'limite_centavos' => 1000000,
            'dia_fechamento' => 8, 'dia_vencimento' => 16,
        ]);
        $this->ids['conta_reserva'] = $this->inserir('contas', ['perfil_id' => $pessoal, 'tipo' => 'investimento', 'nome' => 'Reserva']);
        $this->ids['investimento'] = $this->inserir('investimentos', [
            'perfil_id' => $pessoal, 'conta_id' => $this->ids['conta_reserva'], 'tipo' => 'cdb', 'resgate' => 'no_dia',
        ]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function acao(): GravarAbertura
    {
        return new GravarAbertura(new GravarLancamento(new Date('2027-01-15'), $this->ids['usuario']));
    }

    /**
     * @return array<string, mixed>
     */
    private function parcelada(int $faltam = 10, int $total = 12): array
    {
        return [
            'chave_envio' => Text::uuid(),
            'cartao_id' => $this->ids['cartao'],
            'descricao' => 'Geladeira',
            'categoria_id' => $this->ids['categoria_refeicao'],
            'data' => new Date('2026-10-25'),
            'valor_parcela' => 24000,
            'total' => $total,
            'faltam' => $faltam,
        ];
    }

    /**
     * @return array<string, int> Mês da fatura (Y-m) => total no cartão.
     */
    private function faturas(int $cartao): array
    {
        $linhas = $this->conexao->execute(
            'SELECT DATE_FORMAT(f.mes, \'%Y-%m\') AS mes, SUM(-l.valor_centavos) AS total
             FROM linhas_lancamento l JOIN lancamentos x ON x.id = l.lancamento_id
             JOIN faturas f ON f.id = l.fatura_id
             WHERE f.cartao_id = ? AND x.deleted_at IS NULL GROUP BY f.mes ORDER BY f.mes',
            [$cartao],
        )->fetchAll('assoc');

        return array_map('intval', array_column($linhas, 'total', 'mes'));
    }

    /**
     * @return array<string, int> Competência (Y-m) => gasto.
     */
    private function gastos(): array
    {
        $linhas = $this->conexao->execute(
            'SELECT DATE_FORMAT(l.competencia, \'%Y-%m\') AS mes, SUM(l.valor_centavos) AS total
             FROM linhas_lancamento l JOIN lancamentos x ON x.id = l.lancamento_id
             WHERE l.categoria_id IS NOT NULL AND x.deleted_at IS NULL GROUP BY l.competencia ORDER BY l.competencia',
        )->fetchAll('assoc');

        return array_map('intval', array_column($linhas, 'total', 'mes'));
    }

    public function testFaturaFechadaEAVistaViramDividaDeAbertura(): void
    {
        $this->acao()->cartoes([$this->ids['cartao'] => ['fechada' => 132100, 'aberta' => 45000]]);

        $this->assertSame(['2027-01' => 132100, '2027-02' => 45000], $this->faturas($this->ids['cartao']));
        $this->assertSame(-177100, $this->saldo('cartao'));
        $this->assertSame(177100, $this->saldo('patrimonio'));
        // Dívida de abertura não é gasto de 2027.
        $this->assertSame([], $this->gastos());
    }

    public function testCartaoSemFaturaFechadaEmAbertoSoTemAAberta(): void
    {
        $this->acao()->cartoes([$this->ids['cartao_b'] => ['aberta' => 30000]]);
        $this->assertSame(['2027-01' => 30000], $this->faturas($this->ids['cartao_b']));

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Cartão B não tem fatura fechada que vence depois de 31/12/2026.');
        $this->acao()->cartoes([$this->ids['cartao_b'] => ['fechada' => 1000]]);
    }

    public function testCartaoMudaEZeraSemDuplicar(): void
    {
        $this->acao()->cartoes([$this->ids['cartao'] => ['fechada' => 132100, 'aberta' => 45000]]);
        $this->acao()->cartoes([$this->ids['cartao'] => ['fechada' => 100000, 'aberta' => 0]]);

        $this->assertSame(['2027-01' => 100000], $this->faturas($this->ids['cartao']));
        $posicao = (new PosicaoDeAbertura())->ler();
        $this->assertSame(['fechada' => 100000, 'aberta' => 0], $posicao['cartoes'][$this->ids['cartao']]);
        $this->assertSame(4, $posicao['passo']);
    }

    public function testCartaoDeOutroPerfilERecusado(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->acao()->cartoes([999999 => ['aberta' => 1000]]);
    }

    public function testParcelasQueFaltamCaemUmaPorFaturaDesdeJaneiro(): void
    {
        $compra = $this->acao()->parcelada($this->parcelada());

        $this->assertSame(12, $compra->parcelas);
        $this->assertSame(288000, $compra->valor_total_centavos);
        $faturas = $this->faturas($this->ids['cartao']);
        $this->assertCount(10, $faturas);
        $this->assertSame(24000, $faturas['2027-02']);
        $this->assertSame(24000, $faturas['2027-11']);
        $gastos = $this->gastos();
        $this->assertSame(['2027-01', '2027-02'], array_slice(array_keys($gastos), 0, 2));
        $this->assertSame(240000, array_sum($gastos));
        $numeros = $this->conexao->execute(
            'SELECT MIN(parcela), MAX(parcela) FROM linhas_lancamento WHERE lancamento_id = ?',
            [$compra->id],
        )->fetch();
        $this->assertSame([3, 12], array_map('intval', $numeros));
    }

    public function testParceladaInvalidaERecusada(): void
    {
        $casos = [
            'faltam > total' => [['faltam' => 13], 'Faltam mais parcelas do que o total.'],
            'total 1' => [['total' => 1, 'faltam' => 1], 'Compra parcelada tem de 2 a 48 parcelas.'],
            'valor zero' => [['valor_parcela' => 0], 'Informe o valor da parcela.'],
            'data de 2027' => [['data' => new Date('2027-01-02')], 'A compra é de antes de 01/01/2027.'],
            'cartão de fora' => [['cartao_id' => 999999], 'Escolha o cartão.'],
        ];
        foreach ($casos as $nome => [$troca, $mensagem]) {
            try {
                $this->acao()->parcelada($troca + $this->parcelada());
                $this->fail("Gravou: $nome");
            } catch (LancamentoRecusadoException $erro) {
                $this->assertSame($mensagem, $erro->getMessage(), $nome);
            }
        }
        $this->assertSame(0, $this->contar('lancamentos'));
    }

    public function testExcluirParceladaTiraAsParcelas(): void
    {
        $compra = $this->acao()->parcelada($this->parcelada());

        $this->acao()->excluirParcelada($compra->id);

        $this->assertSame([], $this->faturas($this->ids['cartao']));
        $this->assertSame([], (new PosicaoDeAbertura())->ler()['parceladas']);
    }

    public function testCorrigirParceladaTrocaSemDuplicar(): void
    {
        $compra = $this->acao()->parcelada($this->parcelada());

        $nova = $this->acao()->parcelada(['substitui' => $compra->id, 'faltam' => 8, 'chave_envio' => Text::uuid()] + $this->parcelada());

        $parceladas = (new PosicaoDeAbertura())->ler()['parceladas'];
        $this->assertCount(1, $parceladas);
        $this->assertSame($nova->id, $parceladas[0]['id']);
        $this->assertSame(8, $parceladas[0]['faltam']);
        $this->assertSame(-192000, $this->saldo('cartao'));
    }

    public function testCorrigirParceladaQueNaoEDaAberturaERecusado(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Compra parcelada não encontrada na Abertura.');

        $this->acao()->parcelada(['substitui' => 999999] + $this->parcelada());
    }

    public function testPosicaoMostraAParceladaEQuantoFalta(): void
    {
        $this->acao()->parcelada($this->parcelada());
        $this->acao()->parcelada(['faltam' => 9, 'total' => 10, 'valor_parcela' => 36000, 'descricao' => 'Curso'] + $this->parcelada());

        $posicao = (new PosicaoDeAbertura())->ler();

        $this->assertCount(2, $posicao['parceladas']);
        $this->assertSame('Geladeira', $posicao['parceladas'][0]['descricao']);
        $this->assertSame(10, $posicao['parceladas'][0]['faltam']);
        $this->assertSame(240000, $posicao['parceladas'][0]['falta_pagar']);
        $this->assertSame(240000 + 324000, $posicao['totalParcelas']);
    }

    public function testInvestimentoEntraContraOPatrimonio(): void
    {
        $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 1200000, 'aplicado' => 1100000]]);

        $this->assertSame(1200000, $this->saldo('reserva'));
        $this->assertSame(-1200000, $this->saldo('patrimonio'));
        $linha = $this->conexao->execute(
            'SELECT aplicado_inicial_centavos, rendimento_anterior_centavos FROM investimentos WHERE id = ?',
            [$this->ids['investimento']],
        )->fetch();
        $this->assertSame([1100000, 100000], array_map('intval', $linha));
        $posicao = (new PosicaoDeAbertura())->ler();
        $this->assertSame(1200000, $posicao['investimentos'][$this->ids['investimento']]);
        $this->assertSame(1200000, $posicao['totalInvestimentos']);
        $this->assertSame(6, $posicao['passo']);
    }

    public function testInvestimentoComParteDaPessoa(): void
    {
        $this->conexao->execute(
            'UPDATE investimentos SET pessoa_conta_id = ?, parte_pessoa = 25 WHERE id = ?',
            [$this->ids['conta_mae'], $this->ids['investimento']],
        );

        $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 400000]]);

        $this->assertSame(400000, $this->saldo('reserva'));
        $this->assertSame(-100000, $this->saldo('mae'));
        $this->assertSame(-300000, $this->saldo('patrimonio'));
        $posicao = (new PosicaoDeAbertura())->ler();
        $this->assertSame(300000, $posicao['totalInvestimentos']);
        $this->assertSame(0, $posicao['totalTerceiros']);
    }

    public function testInvestimentoMudaSemDuplicar(): void
    {
        $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 400000]]);
        $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 500000]]);

        $this->assertSame(500000, $this->saldo('reserva'));
        $this->assertSame(1, (int)$this->conexao->execute("SELECT COUNT(*) FROM lancamentos WHERE deleted_at IS NULL")->fetchColumn(0));
    }

    public function testAplicadoMaiorQueOSaldoGuardaRendimentoNegativo(): void
    {
        $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 90000, 'aplicado' => 100000]]);

        $rendeu = $this->conexao->execute('SELECT rendimento_anterior_centavos FROM investimentos WHERE id = ?', [$this->ids['investimento']])->fetchColumn(0);
        $this->assertSame(-10000, (int)$rendeu);
    }

    public function testContasFixasAvancaParaOPasso7(): void
    {
        $this->acao()->contasFixas();

        $this->assertSame(7, (new PosicaoDeAbertura())->ler()['passo']);
    }

    public function testPatrimonioContaTudo(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000, $this->ids['conta_bradesco'] => 300000]);
        $this->acao()->terceiros([$this->ids['conta_mae'] => [$this->ids['conta_bradesco'] => 30000]]);
        $this->acao()->cartoes([$this->ids['cartao'] => ['fechada' => 100000, 'aberta' => 20000]]);
        $this->acao()->parcelada($this->parcelada());
        $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 1000000]]);

        $posicao = (new PosicaoDeAbertura())->ler();

        $this->assertSame(800000, $posicao['totalContas']);
        $this->assertSame(30000, $posicao['totalTerceiros']);
        $this->assertSame(1000000, $posicao['totalInvestimentos']);
        $this->assertSame(120000 + 240000, $posicao['totalCartoes']);
        $this->assertSame(800000 - 30000 + 1000000 - 360000, $posicao['patrimonio']);
    }

    public function testTravarImpedeMudarEReabrirLibera(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000]);
        $this->acao()->travar();
        $this->assertTrue((new PosicaoDeAbertura())->ler()['travada']);

        foreach ([
            fn() => $this->acao()->saldos([$this->ids['conta_inter'] => 1]),
            fn() => $this->acao()->cartoes([$this->ids['cartao'] => ['aberta' => 1]]),
            fn() => $this->acao()->parcelada($this->parcelada()),
            fn() => $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 1]]),
            fn() => $this->acao()->terceiros([]),
            fn() => $this->acao()->parcelas(),
            fn() => $this->acao()->contasFixas(),
            fn() => $this->acao()->travar(),
        ] as $mudanca) {
            try {
                $mudanca();
                $this->fail('Mudou a Abertura travada.');
            } catch (LancamentoRecusadoException $erro) {
                $this->assertSame('A Abertura está travada. Reabra para mudar.', $erro->getMessage());
            }
        }

        $this->acao()->reabrir();
        $this->acao()->saldos([$this->ids['conta_inter'] => 450000]);
        $this->assertSame(450000, $this->saldo('inter'));
        $acoes = $this->conexao->execute(
            "SELECT acao FROM historico_alteracoes WHERE entidade = 'perfis' ORDER BY id",
        )->fetchAll();
        $this->assertSame(['travou', 'reabriu'], array_column($acoes, 0));
    }

    /**
     * A trava vale em qualquer tela (Movimentações, Faturas, Investimentos e o Desfazer): o
     * GravarLancamento recusa mudar o que é da Abertura depois de travada.
     */
    public function testTravadaNaoMudaPorOutraTela(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000]);
        $compra = $this->acao()->parcelada($this->parcelada());
        $gravar = new GravarLancamento(new Date('2027-01-15'), $this->ids['usuario']);
        $gasto = $gravar->criar($this->despesa());
        $this->acao()->travar();
        $saldo = $this->conexao->execute("SELECT id, versao FROM lancamentos WHERE tipo = 'abertura' AND deleted_at IS NULL")->fetch('assoc');
        $versaoDaCompra = (int)$this->conexao->execute('SELECT versao FROM lancamentos WHERE id = ?', [$compra->id])->fetchColumn(0);

        foreach ([
            fn() => $gravar->excluir((int)$saldo['id'], (int)$saldo['versao']),
            fn() => $gravar->excluir($compra->id, $versaoDaCompra),
            fn() => $gravar->editar($compra->id, $versaoDaCompra, ['descricao' => 'Outra']),
        ] as $mudanca) {
            try {
                $mudanca();
                $this->fail('Mudou a Abertura travada por fora.');
            } catch (LancamentoRecusadoException $erro) {
                $this->assertSame('A Abertura está travada. Reabra para mudar.', $erro->getMessage());
            }
        }
        $this->assertSame(500000, $this->saldo('inter') + 8200);

        // O que não é da Abertura continua mudando normalmente.
        $gravar->excluir($gasto->id, $gasto->versao);
        $this->assertSame(500000, $this->saldo('inter'));
    }

    public function testReabrirSemEstarTravadaERecusado(): void
    {
        $this->expectExceptionMessage('A Abertura não está travada.');

        $this->acao()->reabrir();
    }

    public function testCompraDaAberturaNaoSeEditaPelaFatura(): void
    {
        $compra = $this->acao()->parcelada($this->parcelada());
        $versao = (int)$this->conexao->execute('SELECT versao FROM lancamentos WHERE id = ?', [$compra->id])->fetchColumn(0);

        $this->expectExceptionMessage('Esta compra veio da Abertura: corrija no passo 4 da Abertura.');
        (new EditarCompraNoCartao(new GravarLancamento(new Date('2027-01-15'), $this->ids['usuario']), new Date('2027-01-15')))
            ->editar($compra->id, $versao, ['parcelas' => 12, 'valor_centavos' => 288000, 'categoria_id' => $this->ids['categoria_refeicao'], 'descricao' => 'Outra']);
    }

    /**
     * O saldo digitado no passo 1 já somava o investimento: sai da conta, não do patrimônio.
     */
    public function testInvestimentoQueJaEstavaNoSaldoDaContaNaoContaDuasVezes(): void
    {
        $inter = $this->ids['conta_inter'];
        $id = $this->ids['investimento'];
        $this->acao()->saldos([$inter => 500000]);
        $this->acao()->investimentos([$id => ['saldo' => 300000, 'conta' => $inter]]);
        // Salvar de novo não desconta outra vez, nem sem repetir a resposta.
        $this->acao()->investimentos([$id => ['saldo' => 300000, 'conta' => $inter]]);
        $this->acao()->investimentos([$id => ['saldo' => 300000]]);
        $this->acao()->saldos([$inter => 500000]);

        $this->assertSame([200000, 300000, -500000], [$this->saldo('inter'), $this->saldo('reserva'), $this->saldo('patrimonio')]);
        $posicao = (new PosicaoDeAbertura())->ler();
        // O passo 1 continua mostrando o que foi digitado.
        $this->assertSame(500000, $posicao['saldos'][$inter]);
        $this->assertSame([$id => $inter], $posicao['separado']);
        $this->assertSame([$inter => 300000], $posicao['investidoDaConta']);
        $this->assertSame([200000, 300000, 500000], [$posicao['totalContas'], $posicao['totalInvestimentos'], $posicao['patrimonio']]);
    }

    public function testTrocarARespostaComOMesmoValorMudaAConta(): void
    {
        $inter = $this->ids['conta_inter'];
        $id = $this->ids['investimento'];
        $this->acao()->saldos([$inter => 500000]);
        $this->acao()->investimentos([$id => ['saldo' => 300000]]);
        $this->assertSame(500000, $this->saldo('inter'));

        $this->acao()->investimentos([$id => ['saldo' => 300000, 'conta' => $inter]]);
        $this->assertSame(200000, $this->saldo('inter'));

        $this->acao()->investimentos([$id => ['saldo' => 300000, 'conta' => null]]);
        $this->assertSame([500000, 300000, -800000], [$this->saldo('inter'), $this->saldo('reserva'), $this->saldo('patrimonio')]);
    }

    public function testInvestimentoDentroDaContaComParteDaPessoa(): void
    {
        $this->conexao->execute(
            'UPDATE investimentos SET pessoa_conta_id = ?, parte_pessoa = 25 WHERE id = ?',
            [$this->ids['conta_mae'], $this->ids['investimento']],
        );
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000]);

        $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 400000, 'conta' => $this->ids['conta_inter']]]);

        $this->assertSame(
            [100000, 400000, -100000, -400000],
            [$this->saldo('inter'), $this->saldo('reserva'), $this->saldo('mae'), $this->saldo('patrimonio')],
        );
        $posicao = (new PosicaoDeAbertura())->ler();
        $this->assertSame([100000, 300000, 400000], [$posicao['totalContas'], $posicao['totalInvestimentos'], $posicao['patrimonio']]);
    }

    public function testInvestidoNaoPassaDoMeuDinheiroNaConta(): void
    {
        $inter = $this->ids['conta_inter'];
        $investir = fn(int $valor) => $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => $valor, 'conta' => $inter]]);
        $this->acao()->saldos([$inter => 500000]);
        $this->acao()->terceiros([$this->ids['conta_mae'] => [$inter => 100000]]);
        $investir(400000);
        $this->assertSame(100000, $this->saldo('inter'));

        foreach ([
            fn() => $investir(400001),
            fn() => $this->acao()->terceiros([$this->ids['conta_mae'] => [$inter => 100001]]),
            fn() => $this->acao()->saldos([$inter => 499999]),
        ] as $mudanca) {
            try {
                $mudanca();
                $this->fail('Aceitou mais do que havia na conta.');
            } catch (LancamentoRecusadoException) {
                $this->assertSame([100000, 400000], [$this->saldo('inter'), $this->saldo('reserva')]);
            }
        }
    }

    public function testInvestimentoSoSaiDeBancoOuCarteira(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->acao()->investimentos([$this->ids['investimento'] => ['saldo' => 100, 'conta' => $this->ids['conta_mae']]]);
    }
}
