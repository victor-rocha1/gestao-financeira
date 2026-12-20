<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Form;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Form\MovimentoForm;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Validação do Movimentar conta (HU-10), uma aba por vez. Dados fictícios.
 */
class MovimentoFormTest extends TestCase
{
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        // A mãe tem R$ 300,00 no Bradesco.
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave(1),
            'tipo' => 'movimento_terceiro',
            'data' => '2027-05-01',
            'valor_total_centavos' => 30000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => 30000],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -30000, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, string> Campo => primeira mensagem.
     */
    private function erros(string $aba, array $dados): array
    {
        $form = new MovimentoForm(new Date('2027-05-14'), $aba);
        $form->validate($dados + ['valor' => '100,00', 'data' => '2027-05-14', 'descricao' => '']);

        return array_map(fn(array $mensagens): string => (string)current($mensagens), $form->getErrors());
    }

    private function id(string $conta): string
    {
        return (string)$this->ids["conta_$conta"];
    }

    public function testTransferenciaValida(): void
    {
        $this->assertSame([], $this->erros('transferir', ['origem_id' => $this->id('inter'), 'destino_id' => $this->id('carteira')]));
    }

    public function testTransferenciaPedeContasDiferentesEComSaldo(): void
    {
        $erros = $this->erros('transferir', ['origem_id' => $this->id('inter'), 'destino_id' => $this->id('inter'), 'valor' => '0']);
        $this->assertSame('Escolha uma conta diferente da de origem.', $erros['destino_id']);
        $this->assertSame('Informe um valor maior que zero.', $erros['valor']);

        $erros = $this->erros('transferir', ['origem_id' => $this->id('mae'), 'destino_id' => $this->id('patrimonio')]);
        $this->assertSame('Escolha a conta.', $erros['origem_id']);
        $this->assertSame('Escolha a conta de destino.', $erros['destino_id']);
    }

    public function testEntradaSuaPedeOQueEntrou(): void
    {
        $erros = $this->erros('entrada', ['conta_id' => $this->id('inter'), 'de_quem' => 'meu', 'categoria_id' => '']);
        $this->assertSame(['categoria_id' => 'Escolha o que entrou.'], $erros);

        $erros = $this->erros('entrada', ['conta_id' => $this->id('inter'), 'de_quem' => 'meu', 'categoria_id' => (string)$this->ids['categoria_refeicao']]);
        $this->assertSame(['categoria_id' => 'Escolha o que entrou.'], $erros);

        $this->assertSame([], $this->erros('entrada', ['conta_id' => $this->id('inter'), 'de_quem' => 'meu', 'categoria_id' => (string)$this->ids['categoria_salario']]));
    }

    public function testEntradaDaMaeDispensaACategoria(): void
    {
        $this->assertSame([], $this->erros('entrada', ['conta_id' => $this->id('bradesco'), 'de_quem' => $this->id('mae')]));
        $erros = $this->erros('entrada', ['conta_id' => $this->id('bradesco'), 'de_quem' => $this->id('inter')]);
        $this->assertSame('Escolha de quem é o dinheiro.', $erros['de_quem']);
    }

    public function testRetiradaPerguntaParaOndeEDeQuem(): void
    {
        $erros = $this->erros('retirada', ['conta_id' => $this->id('bradesco'), 'destino_id' => '', 'de_quem' => '']);
        $this->assertSame('Escolha para onde foi.', $erros['destino_id']);
        $this->assertSame('Escolha de quem é o dinheiro.', $erros['de_quem']);

        $this->assertSame([], $this->erros('retirada', ['conta_id' => $this->id('bradesco'), 'destino_id' => $this->id('mae'), 'de_quem' => $this->id('mae')]));
    }

    public function testRetiradaMaiorQueODisponivel(): void
    {
        $erros = $this->erros('retirada', [
            'conta_id' => $this->id('bradesco'),
            'destino_id' => $this->id('carteira'),
            'de_quem' => $this->id('mae'),
            'valor' => '300,01',
        ]);
        $this->assertSame(['valor' => 'Maior que o disponível: R$ 300,00 dela nesta conta.'], $erros);

        $erros = $this->erros('retirada', ['conta_id' => $this->id('bradesco'), 'destino_id' => $this->id('carteira'), 'de_quem' => 'meu']);
        $this->assertSame(['valor' => 'Maior que o disponível: R$ 0,00 seu nesta conta.'], $erros);
    }

    public function testRetiradaSuaEntregueAMae(): void
    {
        $erros = $this->erros('retirada', ['conta_id' => $this->id('bradesco'), 'destino_id' => $this->id('mae'), 'de_quem' => 'meu', 'valor' => '1,00']);
        $this->assertStringContainsString('lance pelo botão Lançar', $erros['de_quem']);
    }

    public function testAjustePedeSaldoEMotivo(): void
    {
        $erros = $this->erros('ajustar', ['conta_id' => $this->id('inter'), 'saldo' => '', 'motivo' => 'Qualquer']);
        $this->assertSame('Informe o saldo do aplicativo do banco.', $erros['saldo']);
        $this->assertSame('Escolha o motivo da diferença.', $erros['motivo']);

        $erros = $this->erros('ajustar', ['conta_id' => $this->id('bradesco'), 'saldo' => '300,00', 'motivo' => 'Rendimento da conta']);
        $this->assertSame(['saldo' => 'O saldo já está igual ao do banco.'], $erros);

        $this->assertSame([], $this->erros('ajustar', ['conta_id' => $this->id('inter'), 'saldo' => '10,00', 'motivo' => 'Outro motivo', 'valor' => '']));
    }

    public function testDataComoNoLancar(): void
    {
        $base = ['origem_id' => $this->id('inter'), 'destino_id' => $this->id('carteira')];
        $this->assertSame('A data não pode ser no futuro.', $this->erros('transferir', ['data' => '2027-05-15'] + $base)['data']);
        $this->assertSame('Antes de 01/01/2027, só pela Abertura.', $this->erros('transferir', ['data' => '2026-12-31'] + $base)['data']);
    }

    public function testLimpar(): void
    {
        $limpo = MovimentoForm::limpar([
            'valor' => '1.234,56',
            'data' => '2027-05-10',
            'descricao' => '  ',
            'conta_id' => $this->id('bradesco'),
            'destino_id' => $this->id('carteira'),
            'de_quem' => $this->id('mae'),
            'saldo' => '10,00',
            'motivo' => 'Outro motivo',
        ]);

        $this->assertSame(123456, $limpo['valor_centavos']);
        $this->assertSame('2027-05-10', $limpo['data']->format('Y-m-d'));
        $this->assertNull($limpo['descricao']);
        $this->assertSame($this->ids['conta_mae'], $limpo['pessoa_id']);
        $this->assertSame($this->ids['conta_carteira'], $limpo['destino_id']);
        $this->assertSame(1000, $limpo['saldo_centavos']);
        $this->assertNull(MovimentoForm::limpar(['de_quem' => 'meu'])['pessoa_id']);
    }
}
