<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Form;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Form\AplicacaoForm;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use InvalidArgumentException;

/**
 * Validação de Aplicar e Resgatar (HU-24). Dados fictícios.
 */
class AplicacaoFormTest extends TestCase
{
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->ids['investimento'] = $this->investimento('Aplicação de exemplo');
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function investimento(string $nome, ?string $arquivada = null, ?string $excluida = null): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => $nome, 'arquivada_em' => $arquivada]);

        return $this->inserir('investimentos', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'tipo' => 'cdb',
            'resgate' => 'no_dia',
            'excluida_em' => $excluida,
        ]);
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, string> Campo => primeira mensagem.
     */
    private function erros(string $aba, array $dados = []): array
    {
        $form = new AplicacaoForm(new Date('2027-05-14'), $aba);
        $form->validate($dados + [
            'valor' => '100,00',
            'conta_id' => (string)$this->ids['conta_inter'],
            'investimento_id' => (string)$this->ids['investimento'],
            'data' => '2027-05-14',
            'descricao' => '',
        ]);

        return array_map(fn(array $mensagens): string => (string)current($mensagens), $form->getErrors());
    }

    public function testValidosNasDuasAbas(): void
    {
        $this->assertSame([], $this->erros('aplicar'));
        $this->assertSame([], $this->erros('resgatar'));
        $this->assertSame([], $this->erros('resgatar', ['imposto' => '']));
        $this->assertSame([], $this->erros('resgatar', ['imposto' => '99,99']));
    }

    public function testVazioDizOQueFalta(): void
    {
        $vazio = ['valor' => '', 'conta_id' => '', 'investimento_id' => '', 'data' => ''];

        $this->assertEquals([
            'valor' => 'Informe um valor maior que zero.',
            'conta_id' => 'Escolha a conta.',
            'investimento_id' => 'Escolha a aplicação.',
            'data' => 'Informe a data.',
        ], $this->erros('aplicar', $vazio));
    }

    public function testSoAplicacaoAtivaEContaDeBancoOuCarteira(): void
    {
        $mensagem = ['investimento_id' => 'Escolha a aplicação.'];
        $this->assertSame($mensagem, $this->erros('aplicar', ['investimento_id' => (string)$this->investimento('Arquivada', '2027-05-01 10:00:00')]));
        $this->assertSame($mensagem, $this->erros('aplicar', ['investimento_id' => (string)$this->investimento('Excluída', null, '2027-05-01 10:00:00')]));
        $this->assertSame($mensagem, $this->erros('aplicar', ['investimento_id' => ['1']]));
        $this->assertSame(['conta_id' => 'Escolha a conta.'], $this->erros('resgatar', ['conta_id' => (string)$this->ids['conta_mae']]));
        $this->assertSame(['conta_id' => 'Escolha a conta.'], $this->erros('resgatar', ['conta_id' => (string)$this->ids['conta_vr']]));
    }

    public function testImposto(): void
    {
        $this->assertSame(['imposto' => 'O imposto precisa ser menor que o valor do resgate.'], $this->erros('resgatar', ['imposto' => '100,00']));
        $this->assertSame(['imposto' => 'Informe o imposto só com números, como 12,34.'], $this->erros('resgatar', ['imposto' => 'abc']));
        // Na aba Aplicar o campo não existe: o que vier é ignorado.
        $this->assertSame([], $this->erros('aplicar', ['imposto' => 'abc']));
    }

    public function testLimpar(): void
    {
        $this->assertEquals([
            'valor_centavos' => 123456,
            'imposto_centavos' => 1234,
            'data' => new Date('2027-05-10'),
            'descricao' => null,
            'conta_id' => 3,
            'investimento_id' => 4,
        ], AplicacaoForm::limpar(['valor' => '1.234,56', 'imposto' => '12,34', 'data' => '2027-05-10', 'descricao' => ' ', 'conta_id' => '3', 'investimento_id' => '4']));
        $this->assertSame(0, AplicacaoForm::limpar(['valor' => '1,00', 'data' => '2027-05-10', 'conta_id' => '3', 'investimento_id' => '4'])['imposto_centavos']);
    }

    public function testAbaDesconhecida(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AplicacaoForm(new Date('2027-05-14'), 'outra');
    }
}
