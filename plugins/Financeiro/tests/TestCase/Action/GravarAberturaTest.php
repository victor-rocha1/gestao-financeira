<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarAbertura;
use Financeiro\Action\GravarLancamento;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\PosicaoDeAbertura;
use Financeiro\Service\SaldosDasContas;

/**
 * Abertura (HU-14): os saldos de 31/12/2026 contra o patrimônio inicial e o dinheiro da pessoa
 * guardado nas contas. Dados fictícios.
 */
class GravarAberturaTest extends TestCase
{
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function acao(string $hoje = '2027-01-15'): GravarAbertura
    {
        return new GravarAbertura(new GravarLancamento(new Date($hoje), $this->ids['usuario']));
    }

    private function aberturas(): int
    {
        return (int)$this->conexao->execute(
            "SELECT COUNT(*) FROM lancamentos WHERE tipo = 'abertura' AND deleted_at IS NULL AND data = '2026-12-31'",
        )->fetchColumn(0);
    }

    /**
     * @return array<string, mixed>
     */
    private function perfil(): array
    {
        return $this->conexao->execute(
            'SELECT abertura_passo, abertura_data, abertura_concluida_em FROM perfis WHERE id = ?',
            [$this->ids['perfil_pessoal']],
        )->fetch('assoc');
    }

    public function testCadaSaldoELancadoContraOPatrimonio(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000, $this->ids['conta_carteira'] => 10000]);

        $this->assertSame(500000, $this->saldo('inter'));
        $this->assertSame(10000, $this->saldo('carteira'));
        $this->assertSame(-510000, $this->saldo('patrimonio'));
        $this->assertSame(2, $this->aberturas());
    }

    public function testSalvarDeNovoTrocaOValorSemDuplicar(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000, $this->ids['conta_carteira'] => 10000]);

        $this->acao()->saldos([$this->ids['conta_inter'] => 450000, $this->ids['conta_carteira'] => 0]);

        $this->assertSame(450000, $this->saldo('inter'));
        $this->assertSame(0, $this->saldo('carteira'));
        $this->assertSame(-450000, $this->saldo('patrimonio'));
        $this->assertSame(1, $this->aberturas());
    }

    public function testDinheiroDaPessoaNaoSomaNoMeuPatrimonio(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000]);

        $this->acao()->terceiros([$this->ids['conta_mae'] => [$this->ids['conta_inter'] => 30000]]);

        $this->assertSame(500000, $this->saldo('inter'));
        $this->assertSame(-30000, $this->saldo('mae'));
        $this->assertSame(-470000, $this->saldo('patrimonio'));
        $this->assertSame(30000, (new SaldosDasContas())->disponivel($this->ids['conta_inter'], $this->ids['conta_mae']));
        $this->assertSame(470000, (new SaldosDasContas())->disponivel($this->ids['conta_inter'], null));
    }

    public function testTerceiroMudaEZeraSemDuplicar(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000]);
        $this->acao()->terceiros([$this->ids['conta_mae'] => [$this->ids['conta_inter'] => 30000]]);
        $this->acao()->terceiros([$this->ids['conta_mae'] => [$this->ids['conta_inter'] => 20000]]);
        $this->assertSame(-20000, $this->saldo('mae'));
        $this->assertSame(2, $this->aberturas());

        $this->acao()->terceiros([$this->ids['conta_mae'] => [$this->ids['conta_inter'] => 0]]);

        $this->assertSame(0, $this->saldo('mae'));
        $this->assertSame(-500000, $this->saldo('patrimonio'));
        $this->assertSame(1, $this->aberturas());
    }

    public function testGuardadoMaiorQueOSaldoDaContaERecusado(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 10000]);

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('O que é de Conta mae em Conta inter passa do saldo dela em 31/12/2026.');
        $this->acao()->terceiros([$this->ids['conta_mae'] => [$this->ids['conta_inter'] => 10001]]);
    }

    public function testBaixarOSaldoAbaixoDoGuardadoERecusado(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 50000]);
        $this->acao()->terceiros([$this->ids['conta_mae'] => [$this->ids['conta_inter'] => 30000]]);

        $this->expectException(LancamentoRecusadoException::class);
        $this->acao()->saldos([$this->ids['conta_inter'] => 20000]);
    }

    public function testSoContasComSaldo(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->acao()->saldos([$this->ids['conta_mae'] => 1000]);
    }

    public function testValorNegativoERecusado(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->acao()->saldos([$this->ids['conta_inter'] => -1000]);
    }

    public function testJaneiroComecaComReceitaZero(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000]);

        $lista = (new ListaDeMovimentacoes(new Date('2027-01-15')))->listar(['periodo' => '2027-01']);

        $this->assertSame(0, $lista['resumo']['receitas']);
        $this->assertSame([], $lista['itens']);
    }

    public function testFuncionaAntesDe31DeDezembro(): void
    {
        // Dá para fazer a Abertura antes da virada: a data dela é sempre 31/12/2026.
        $this->acao('2026-12-20')->saldos([$this->ids['conta_inter'] => 500000]);

        $this->assertSame(500000, $this->saldo('inter'));
    }

    public function testGuardaOPassoSemTravar(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000]);
        $this->assertSame(2, (int)$this->perfil()['abertura_passo']);
        $this->assertSame('2026-12-31', $this->perfil()['abertura_data']);

        $this->acao()->terceiros([]);

        $this->assertSame(3, (int)$this->perfil()['abertura_passo']);
        $this->assertNull($this->perfil()['abertura_concluida_em']);
        // Voltar ao passo 1 não desfaz o avanço.
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000]);
        $this->assertSame(3, (int)$this->perfil()['abertura_passo']);
    }

    public function testPosicaoSomaOPatrimonio(): void
    {
        $this->acao()->saldos([$this->ids['conta_inter'] => 500000, $this->ids['conta_carteira'] => 10000]);
        $this->acao()->terceiros([$this->ids['conta_mae'] => [$this->ids['conta_inter'] => 30000]]);

        $posicao = (new PosicaoDeAbertura())->ler();

        $this->assertSame(500000, $posicao['saldos'][$this->ids['conta_inter']]);
        $this->assertSame(30000, $posicao['terceiros'][$this->ids['conta_mae']][$this->ids['conta_inter']]);
        $this->assertSame(480000, $posicao['patrimonio']);
        $this->assertSame(510000, $posicao['totalContas']);
        $this->assertSame(30000, $posicao['totalTerceiros']);
        $this->assertSame(3, $posicao['passo']);
    }
}
