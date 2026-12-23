<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;

/**
 * Lançar gasto (HU-09): tira da conta e põe na categoria, numa gravação só. Dados fictícios.
 */
class LancarGastoTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function dados(): array
    {
        return [
            'valor_centavos' => 3250,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-14'),
            'descricao' => 'Lanche de exemplo',
            'chave_envio' => self::chave(7),
        ];
    }

    private function acao(): LancarGasto
    {
        return new LancarGasto(new GravarLancamento(new Date('2027-05-14'), $this->ids['usuario']));
    }

    public function testTiraDaContaEPoeNaCategoria(): void
    {
        $lancamento = $this->acao()->executar($this->dados());

        $this->assertSame('gasto', $lancamento->tipo);
        $this->assertSame(3250, $lancamento->valor_total_centavos);
        $this->assertSame('Lanche de exemplo', $lancamento->descricao);
        $this->assertSame('2027-05-14', $lancamento->data->format('Y-m-d'));
        $this->assertSame(-3250, $this->saldo('inter'));
        $categoria = $this->conexao->execute(
            'SELECT valor_centavos, competencia FROM linhas_lancamento WHERE lancamento_id = ? AND categoria_id = ?',
            [$lancamento->id, $this->ids['categoria_refeicao']],
        )->fetch('assoc');
        $this->assertSame(['valor_centavos' => '3250', 'competencia' => '2027-05-01'], array_map('strval', $categoria));
    }

    public function testMesmoEnvioNaoGravaDuasVezes(): void
    {
        $this->acao()->executar($this->dados());

        try {
            $this->acao()->executar($this->dados());
            $this->fail('Gravou duas vezes');
        } catch (EnvioRepetidoException) {
            $this->assertSame(-3250, $this->saldo('inter'));
        }
    }

    /**
     * Teste de aceite da HU-12: editar um gasto de R$ 82,00 para R$ 90,00 muda o saldo em
     * exatamente R$ 8,00; desfazer volta ao anterior.
     */
    public function testEditarDe82Para90MudaOSaldoEmOito(): void
    {
        $gravar = new GravarLancamento(new Date('2027-05-14'), $this->ids['usuario']);
        $acao = new LancarGasto($gravar);
        $lancamento = $acao->executar(['valor_centavos' => 8200] + $this->dados());
        $antes = $this->saldo('inter');

        $editado = $acao->editar($lancamento->id, 1, ['valor_centavos' => 9000] + $this->dados());

        $this->assertSame(2, $editado->versao);
        $this->assertSame(-800, $this->saldo('inter') - $antes);
        $gravar->desfazerEdicao($lancamento->id, 2);
        $this->assertSame($antes, $this->saldo('inter'));
    }

    public function testTrocarAContaDevolveAAntigaELancaNaNova(): void
    {
        $lancamento = $this->acao()->executar($this->dados());

        $this->acao()->editar($lancamento->id, 1, ['conta_id' => $this->ids['conta_carteira']] + $this->dados());

        $this->assertSame(0, $this->saldo('inter'));
        $this->assertSame(-3250, $this->saldo('carteira'));
    }

    /**
     * HU-36 (A3): gasto de R$ 300,00 em que R$ 100,00 são da mãe. A categoria fica com a sua
     * parte e a conta dela com o que ela deve; o banco perde o total.
     */
    public function testDivididoAParteDelaViraOQueElaDeve(): void
    {
        $lancamento = $this->acao()->executar(['valor_centavos' => 30000, 'pessoa_id' => $this->ids['conta_mae'], 'parte_centavos' => 10000] + $this->dados());

        $this->assertSame(30000, $lancamento->valor_total_centavos);
        $this->assertSame(-30000, $this->saldo('inter'));
        $this->assertSame(10000, $this->saldo('mae'));
        $this->assertSame('20000', (string)$this->conexao->execute(
            'SELECT SUM(valor_centavos) FROM linhas_lancamento WHERE lancamento_id = ? AND categoria_id IS NOT NULL',
            [$lancamento->id],
        )->fetchColumn(0));
    }

    public function testDivisaoRecusada(): void
    {
        foreach ([
            [$this->ids['conta_mae'], 30000, 'A parte dela precisa ser maior que zero e menor que o valor.'],
            [$this->ids['conta_mae'], 0, 'A parte dela precisa ser maior que zero e menor que o valor.'],
            [$this->ids['conta_bradesco'], 100, 'Escolha de quem é.'],
        ] as $indice => [$pessoa, $parte, $mensagem]) {
            try {
                $this->acao()->executar(['valor_centavos' => 30000, 'pessoa_id' => $pessoa, 'parte_centavos' => $parte, 'chave_envio' => self::chave(70 + $indice)] + $this->dados());
                $this->fail('Devia ser recusado.');
            } catch (LancamentoRecusadoException $recusado) {
                $this->assertSame($mensagem, $recusado->getMessage());
            }
        }
        $this->assertSame(0, $this->contar('lancamentos'));
    }
}
