<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;

/**
 * Uma operação de cada tipo usado no MVP 1 (Arquitetura: "Como cada operação é gravada"),
 * conferindo o saldo das duas pontas e o total. Valores fictícios.
 */
class OperacoesTest extends TestCase
{
    use DadosDoPerfilTrait;

    private GravarLancamento $gravar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->gravar = new GravarLancamento(new Date('2027-01-15'), $this->ids['usuario']);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function categoria(string $nome): int
    {
        return (int)$this->conexao->execute(
            'SELECT COALESCE(SUM(valor_centavos), 0) FROM linhas_lancamento WHERE categoria_id = ?',
            [$this->ids["categoria_$nome"]],
        )->fetchColumn(0);
    }

    private function assertTotalZero(): void
    {
        $total = (int)$this->conexao->execute('SELECT SUM(valor_centavos) FROM linhas_lancamento')->fetchColumn(0);
        $this->assertSame(0, $total);
    }

    /**
     * @param array<int, array<string, mixed>> $linhas
     */
    private function lancar(string $tipo, int $total, array $linhas, string $data = '2027-01-10'): void
    {
        $this->gravar->criar([
            'chave_envio' => self::chave(100),
            'tipo' => $tipo,
            'data' => $data,
            'valor_total_centavos' => $total,
            'linhas' => $linhas,
        ]);
    }

    public function testDespesa(): void
    {
        $this->lancar('gasto', 3250, [
            ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => 3250, 'competencia' => '2027-01-01'],
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -3250],
        ]);

        $this->assertSame(-3250, $this->saldo('inter'));
        $this->assertSame(3250, $this->categoria('refeicao'));
        $this->assertTotalZero();
    }

    public function testReceita(): void
    {
        $this->lancar('receita', 10000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 10000],
            ['categoria_id' => $this->ids['categoria_salario'], 'valor_centavos' => -10000, 'competencia' => '2027-01-01'],
        ]);

        $this->assertSame(10000, $this->saldo('inter'));
        $this->assertSame(-10000, $this->categoria('salario'));
        $this->assertTotalZero();
    }

    /**
     * Transferência não é receita nem despesa: não tem linha de categoria (regra 1).
     */
    public function testTransferencia(): void
    {
        $this->lancar('transferencia', 15000, [
            ['conta_id' => $this->ids['conta_carteira'], 'valor_centavos' => 15000],
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -15000],
        ]);

        $this->assertSame(-15000, $this->saldo('inter'));
        $this->assertSame(15000, $this->saldo('carteira'));
        $this->assertSame(0, $this->categoria('refeicao') + $this->categoria('salario'));
        $this->assertTotalZero();
    }

    /**
     * Dinheiro da mãe guardado no Bradesco: o saldo do banco sobe, e a dívida com ela anula o
     * valor no patrimônio (regra 7). A linha da mãe diz onde o dinheiro está.
     */
    public function testDinheiroDaMae(): void
    {
        $this->lancar('movimento_terceiro', 15000, [
            ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => 15000],
            [
                'conta_id' => $this->ids['conta_mae'],
                'valor_centavos' => -15000,
                'guardado_em_conta_id' => $this->ids['conta_bradesco'],
            ],
        ]);

        $this->assertSame(15000, $this->saldo('bradesco'));
        $this->assertSame(-15000, $this->saldo('mae'));
        $guardado = $this->conexao->execute(
            'SELECT guardado_em_conta_id FROM linhas_lancamento WHERE conta_id = ?',
            [$this->ids['conta_mae']],
        )->fetchColumn(0);
        $this->assertSame($this->ids['conta_bradesco'], (int)$guardado);
        $this->assertTotalZero();
    }

    public function testAjuste(): void
    {
        $this->lancar('ajuste', 500, [
            ['conta_id' => $this->ids['conta_carteira'], 'valor_centavos' => -500],
            ['categoria_id' => $this->ids['categoria_ajuste'], 'valor_centavos' => 500, 'competencia' => '2027-01-01'],
        ]);

        $this->assertSame(-500, $this->saldo('carteira'));
        $this->assertSame(500, $this->categoria('ajuste'));
        $this->assertTotalZero();
    }

    public function testAbertura(): void
    {
        $this->lancar('abertura', 10000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 10000],
            ['conta_id' => $this->ids['conta_patrimonio'], 'valor_centavos' => -10000],
        ], '2026-12-31');

        $this->assertSame(10000, $this->saldo('inter'));
        $this->assertSame(-10000, $this->saldo('patrimonio'));
        $this->assertTotalZero();
    }
}
