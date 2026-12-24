<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarCartao;

/**
 * Cadastro de cartão de crédito (HU-15): a conta do tipo cartão e a linha de cartoes, gravadas
 * juntas. Dados fictícios.
 */
class CadastrarCartaoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private CadastrarCartao $cadastrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->cadastrar = new CadastrarCartao();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function dados(array $troca = []): array
    {
        return $troca + [
            'nome' => 'Cartão de exemplo',
            'banco' => 'inter',
            'limite' => '1.500,00',
            'dia_fechamento' => '8',
            'dia_vencimento' => '16',
            'conta_pagamento_id' => (string)$this->ids['conta_inter'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cartao(int $id): array
    {
        return $this->conexao->execute(
            'SELECT c.*, x.nome, x.tipo, x.banco, x.perfil_id AS perfil_da_conta, x.arquivada_em
             FROM cartoes c JOIN contas x ON x.id = c.conta_id WHERE c.id = ?',
            [$id],
        )->fetch('assoc') ?: [];
    }

    public function testCriaAContaDoTipoCartaoEOCartaoJuntos(): void
    {
        $cartao = $this->cadastrar->criar($this->dados(['nome' => '  Cartão de exemplo ']));

        $this->assertSame([], $cartao->getErrors());
        $linha = $this->cartao($cartao->id);
        $this->assertSame('Cartão de exemplo', $linha['nome']);
        $this->assertSame('cartao', $linha['tipo']);
        $this->assertSame('inter', $linha['banco']);
        $this->assertSame(150000, (int)$linha['limite_centavos']);
        $this->assertSame(8, (int)$linha['dia_fechamento']);
        $this->assertSame(16, (int)$linha['dia_vencimento']);
        $this->assertSame($this->ids['conta_inter'], (int)$linha['conta_pagamento_id']);
        $this->assertSame($this->ids['perfil_pessoal'], (int)$linha['perfil_id']);
        $this->assertSame($this->ids['perfil_pessoal'], (int)$linha['perfil_da_conta']);
    }

    public function testLimiteDiasEContaDePagamentoSaoConferidos(): void
    {
        $casos = [
            'limite' => [['limite' => ''], ['limite' => '0'], ['limite' => '-5'], ['limite' => 'dez']],
            'dia_fechamento' => [['dia_fechamento' => '0'], ['dia_fechamento' => '32'], ['dia_fechamento' => '']],
            'dia_vencimento' => [['dia_vencimento' => '0'], ['dia_vencimento' => '32']],
            'conta_pagamento_id' => [
                ['conta_pagamento_id' => ''],
                ['conta_pagamento_id' => (string)$this->ids['conta_mae']],
                ['conta_pagamento_id' => (string)$this->ids['conta_vr']],
            ],
        ];
        foreach ($casos as $campo => $trocas) {
            foreach ($trocas as $troca) {
                $cartao = $this->cadastrar->criar($this->dados($troca));
                $this->assertArrayHasKey($campo, $cartao->getErrors(), json_encode($troca) ?: '');
            }
        }
        $this->assertSame(0, $this->contar('cartoes'));
        $this->assertSame(6, $this->contar('contas'));
    }

    public function testNomeObrigatorioEUnicoEntreAsContas(): void
    {
        $vazio = $this->cadastrar->criar($this->dados(['nome' => ' ']));
        $repetido = $this->cadastrar->criar($this->dados(['nome' => 'Conta inter']));

        $this->assertArrayHasKey('nome', $vazio->getErrors()['conta'] ?? []);
        $this->assertArrayHasKey('nome', $repetido->getErrors()['conta'] ?? []);
        $this->assertSame(0, $this->contar('cartoes'));
        $this->assertSame(6, $this->contar('contas'));
    }

    public function testBancoVazioEOutroBanco(): void
    {
        $cartao = $this->cadastrar->criar($this->dados(['banco' => '']));

        $this->assertSame([], $cartao->getErrors());
        $this->assertNull($this->cartao($cartao->id)['banco']);
    }

    public function testEditarTrocaTudoMenosOTipo(): void
    {
        $cartao = $this->cadastrar->criar($this->dados());

        $editado = $this->cadastrar->editar($cartao->id, $this->dados([
            'nome' => 'Outro nome',
            'banco' => 'bradesco',
            'limite' => '2.000',
            'dia_fechamento' => '31',
            'dia_vencimento' => '10',
            'conta_pagamento_id' => (string)$this->ids['conta_bradesco'],
            'tipo' => 'banco',
        ]));

        $this->assertSame([], $editado->getErrors());
        $linha = $this->cartao($cartao->id);
        $this->assertSame('Outro nome', $linha['nome']);
        $this->assertSame('cartao', $linha['tipo']);
        $this->assertSame('bradesco', $linha['banco']);
        $this->assertSame(200000, (int)$linha['limite_centavos']);
        $this->assertSame(31, (int)$linha['dia_fechamento']);
        $this->assertSame($this->ids['conta_bradesco'], (int)$linha['conta_pagamento_id']);
    }

    public function testEditarComErroNaoGravaNada(): void
    {
        $cartao = $this->cadastrar->criar($this->dados());

        $editado = $this->cadastrar->editar($cartao->id, $this->dados(['nome' => 'Novo', 'limite' => '0']));

        $this->assertArrayHasKey('limite', $editado->getErrors());
        $this->assertSame('Cartão de exemplo', $this->cartao($cartao->id)['nome']);
    }

    public function testArquivarEReativarPelaConta(): void
    {
        $cartao = $this->cadastrar->criar($this->dados());

        $this->cadastrar->arquivar($cartao->id);
        $this->assertNotNull($this->cartao($cartao->id)['arquivada_em']);

        $this->cadastrar->reativar($cartao->id);
        $this->assertNull($this->cartao($cartao->id)['arquivada_em']);
    }

    public function testCartaoDeOutroPerfilNaoAparece(): void
    {
        $contaVr = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'cartao', 'nome' => 'Cartão da empresa']);
        $cartaoVr = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_vr'],
            'conta_id' => $contaVr,
            'limite_centavos' => 100000,
            'dia_fechamento' => 1,
            'dia_vencimento' => 10,
        ]);

        $this->expectException(RecordNotFoundException::class);
        $this->cadastrar->editar($cartaoVr, $this->dados());
    }

    public function testSemBancoEscolhidoValeODoNome(): void
    {
        $cartao = $this->cadastrar->criar($this->dados(['nome' => 'Cartão do Inter', 'banco' => '']));
        $this->assertSame('inter', $this->cartao($cartao->id)['banco']);

        $outro = $this->cadastrar->criar($this->dados(['nome' => 'Cartão Internacional', 'banco' => '']));
        $this->assertNull($this->cartao($outro->id)['banco'], 'Só a palavra inteira.');
    }

    public function testNomeDeUmBancoComOutroEscolhidoERecusado(): void
    {
        $cartao = $this->cadastrar->criar($this->dados(['nome' => 'Cartão do Inter', 'banco' => 'bradesco']));
        $this->assertSame('O nome diz Inter, mas o banco escolhido é Bradesco. Acerte um dos dois.', current($cartao->getError('banco')));
        $this->assertSame(0, $this->contar('cartoes'));

        $certo = $this->cadastrar->criar($this->dados(['nome' => 'Cartão do Inter']));
        $editado = $this->cadastrar->editar($certo->id, $this->dados(['nome' => 'Cartão do Inter', 'banco' => 'bradesco']));
        $this->assertArrayHasKey('banco', $editado->getErrors());
        $this->assertSame('inter', $this->cartao($certo->id)['banco']);
    }
}
