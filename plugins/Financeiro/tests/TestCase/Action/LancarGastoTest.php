<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\EnvioRepetidoException;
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
}
