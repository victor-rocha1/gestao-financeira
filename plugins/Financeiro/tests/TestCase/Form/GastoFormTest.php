<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Form;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Form\GastoForm;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Validação do formulário Lançar gasto (HU-09). Dados fictícios.
 */
class GastoFormTest extends TestCase
{
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $pessoal = $this->ids['perfil_pessoal'];
        $this->ids['principal'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'nome' => 'Transporte']);
        $this->ids['sub'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['principal'], 'nome' => 'Gasolina']);
        $this->ids['sub_arquivada'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['principal'], 'nome' => 'Pedágio', 'arquivada_em' => '2027-01-02 10:00:00']);
        $this->ids['conta_arquivada'] = $this->inserir('contas', ['perfil_id' => $pessoal, 'tipo' => 'banco', 'nome' => 'Conta antiga', 'arquivada_em' => '2027-01-02 10:00:00']);
        $this->ids['categoria_vr'] = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_vr'], 'grupo' => 'gasto', 'nome' => 'Da empresa']);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $troca
     * @return array<string, array<string, string>>
     */
    private function erros(array $troca = []): array
    {
        $form = new GastoForm(new Date('2027-05-14'));
        $form->validate($troca + [
            'valor' => '32,50',
            'categoria_id' => (string)$this->ids['sub'],
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14',
            'descricao' => 'Posto',
        ]);

        return $form->getErrors();
    }

    /**
     * @param array<string, mixed> $troca
     */
    private function mensagem(string $campo, array $troca): ?string
    {
        $erros = $this->erros($troca)[$campo] ?? [];

        return $erros === [] ? null : (string)reset($erros);
    }

    public function testValido(): void
    {
        $this->assertSame([], $this->erros());
        $this->assertSame([], $this->erros(['categoria_id' => (string)$this->ids['categoria_refeicao'], 'descricao' => '']));
        $this->assertSame([], $this->erros(['conta_id' => (string)$this->ids['conta_carteira']]));
    }

    public function testValorZeroOuInvalido(): void
    {
        foreach (['', '0,00', 'abc', '-5,00'] as $valor) {
            $this->assertSame('Informe um valor maior que zero.', $this->mensagem('valor', ['valor' => $valor]), $valor);
        }
    }

    public function testSemCategoria(): void
    {
        $this->assertSame('Escolha com o que foi para salvar.', $this->mensagem('categoria_id', ['categoria_id' => '']));
    }

    public function testPrincipalComSubcategoriaPedeASubcategoria(): void
    {
        $this->assertSame('Escolha a subcategoria.', $this->mensagem('categoria_id', ['categoria_id' => (string)$this->ids['principal']]));
    }

    public function testCategoriaQueNaoEDeGasto(): void
    {
        foreach (['categoria_salario', 'sub_arquivada', 'categoria_vr'] as $nome) {
            $this->assertSame(
                'Escolha com o que foi para salvar.',
                $this->mensagem('categoria_id', ['categoria_id' => (string)$this->ids[$nome]]),
                $nome,
            );
        }
        $this->assertSame('Escolha com o que foi para salvar.', $this->mensagem('categoria_id', ['categoria_id' => 'x']));
    }

    public function testContaInvalida(): void
    {
        foreach (['', (string)$this->ids['conta_mae'], (string)$this->ids['conta_arquivada'], (string)$this->ids['conta_vr'], (string)$this->ids['conta_patrimonio']] as $conta) {
            $this->assertSame('Escolha a conta.', $this->mensagem('conta_id', ['conta_id' => $conta]), $conta);
        }
    }

    public function testDataFuturaOuAntesDoInicio(): void
    {
        $this->assertSame('A data não pode ser no futuro.', $this->mensagem('data', ['data' => '2027-05-15']));
        $this->assertSame('Antes de 01/01/2027, só pela Abertura.', $this->mensagem('data', ['data' => '2026-12-31']));
        $this->assertSame('Informe a data.', $this->mensagem('data', ['data' => '']));
        $this->assertSame('Informe a data.', $this->mensagem('data', ['data' => '2027-02-30']));
    }

    public function testDescricaoLonga(): void
    {
        $this->assertSame('A descrição tem até 160 caracteres.', $this->mensagem('descricao', ['descricao' => str_repeat('a', 161)]));
        $this->assertSame([], $this->erros(['descricao' => str_repeat('á', 160)]));
    }

    /**
     * Cartão de exemplo do perfil aberto (HU-16).
     */
    private function cartao(string $perfil = 'perfil_pessoal', ?string $arquivada = null): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids[$perfil], 'tipo' => 'cartao', 'nome' => 'Cartão ' . $perfil . $arquivada, 'arquivada_em' => $arquivada]);

        return $this->inserir('cartoes', ['perfil_id' => $this->ids[$perfil], 'conta_id' => $conta, 'limite_centavos' => 100000, 'dia_fechamento' => 8, 'dia_vencimento' => 16]);
    }

    public function testNoCartaoPedeCartaoEParcelasEDispensaAConta(): void
    {
        $cartao = (string)$this->cartao();
        $noCartao = ['pagar_com' => 'cartao', 'cartao_id' => $cartao, 'parcelas' => '3', 'conta_id' => ''];

        $this->assertSame([], $this->erros($noCartao));
        $this->assertSame([], $this->erros(['parcelas' => '48'] + $noCartao));
        $this->assertSame('Escolha o cartão.', $this->mensagem('cartao_id', ['cartao_id' => ''] + $noCartao));
        $this->assertSame('Escolha o cartão.', $this->mensagem('cartao_id', ['cartao_id' => (string)$this->cartao('perfil_vr')] + $noCartao));
        $this->assertSame('Escolha o cartão.', $this->mensagem('cartao_id', ['cartao_id' => (string)$this->cartao('perfil_pessoal', '2027-01-02 10:00:00')] + $noCartao));
        foreach (['0', '49', 'x', ''] as $parcelas) {
            $this->assertSame('Escolha de 1 a 48 parcelas.', $this->mensagem('parcelas', ['parcelas' => $parcelas] + $noCartao), $parcelas);
        }
        $this->assertSame('Escolha a conta.', $this->mensagem('conta_id', ['conta_id' => '']));
        $this->assertSame('Escolha conta ou cartão.', $this->mensagem('pagar_com', ['pagar_com' => 'pix']));
    }

    public function testLimparDizComoFoiPago(): void
    {
        $base = ['valor' => '100,00', 'categoria_id' => '7', 'conta_id' => '3', 'data' => '2027-05-14', 'descricao' => ''];

        $conta = GastoForm::limpar($base);
        $cartao = GastoForm::limpar(['pagar_com' => 'cartao', 'cartao_id' => '9', 'parcelas' => '3'] + $base);

        $this->assertSame(['conta', null, 1], [$conta['pagar_com'], $conta['cartao_id'], $conta['parcelas']]);
        $this->assertSame(['cartao', 9, 3, 10000], [$cartao['pagar_com'], $cartao['cartao_id'], $cartao['parcelas'], $cartao['valor_centavos']]);
    }
}
