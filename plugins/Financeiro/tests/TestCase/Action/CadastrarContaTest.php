<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarConta;
use Financeiro\Action\Exception\ContaComMovimentacaoException;
use Financeiro\Action\GravarLancamento;

/**
 * Cadastro de contas (HU-07): banco, carteira e pessoa; editar, arquivar e reativar; apagar
 * só sem movimentação. Dados fictícios.
 */
class CadastrarContaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private CadastrarConta $cadastrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->cadastrar = new CadastrarConta(new DateTime('2027-01-15 10:00:00'));
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function linha(int $id): array
    {
        return $this->conexao->execute('SELECT * FROM contas WHERE id = ?', [$id])->fetch('assoc') ?: [];
    }

    public function testCriaBancoCarteiraEPessoa(): void
    {
        $banco = $this->cadastrar->criar(['nome' => '  Banco novo ', 'tipo' => 'banco', 'banco' => 'inter']);
        $carteira = $this->cadastrar->criar(['nome' => 'Cofrinho', 'tipo' => 'carteira']);
        $pessoa = $this->cadastrar->criar([
            'nome' => 'Tia',
            'tipo' => 'pessoa',
            'guardado_em_conta_id' => (string)$this->ids['conta_bradesco'],
        ]);

        foreach ([$banco, $carteira, $pessoa] as $conta) {
            $this->assertSame([], $conta->getErrors());
            $this->assertSame($this->ids['perfil_pessoal'], (int)$this->linha($conta->id)['perfil_id']);
        }
        $this->assertSame('Banco novo', $this->linha($banco->id)['nome']);
        $this->assertSame('inter', $this->linha($banco->id)['banco']);
        $this->assertSame($this->ids['conta_bradesco'], (int)$this->linha($pessoa->id)['guardado_em_conta_id']);
    }

    public function testTipoForaDestaHistoriaERecusado(): void
    {
        foreach (['cartao', 'investimento', 'socio', 'patrimonio_inicial', 'outro', ''] as $tipo) {
            $conta = $this->cadastrar->criar(['nome' => "Conta $tipo", 'tipo' => $tipo]);
            $this->assertArrayHasKey('tipo', $conta->getErrors(), $tipo);
        }
        $this->assertSame(6, $this->contar('contas'));
    }

    public function testNomeObrigatorioEUnicoNoPerfil(): void
    {
        $this->assertArrayHasKey('nome', $this->cadastrar->criar(['nome' => '   ', 'tipo' => 'carteira'])->getErrors());
        $this->assertArrayHasKey('nome', $this->cadastrar->criar(['nome' => 'Conta inter', 'tipo' => 'banco'])->getErrors());
        $this->assertArrayHasKey('nome', $this->cadastrar->criar(['nome' => str_repeat('a', 81), 'tipo' => 'banco'])->getErrors());

        // O mesmo nome no outro perfil não conta.
        $this->assertSame([], $this->cadastrar->criar(['nome' => 'Conta da empresa', 'tipo' => 'banco'])->getErrors());
    }

    public function testPessoaPrecisaDeOndeEstaGuardado(): void
    {
        $invalidos = [null, '', (string)$this->ids['conta_mae'], (string)$this->ids['conta_patrimonio'], (string)$this->ids['conta_vr'], '999999999'];
        foreach ($invalidos as $guardado) {
            $conta = $this->cadastrar->criar(['nome' => 'Tia', 'tipo' => 'pessoa', 'guardado_em_conta_id' => $guardado]);
            $this->assertArrayHasKey('guardado_em_conta_id', $conta->getErrors(), (string)$guardado);
        }

        $conta = $this->cadastrar->criar([
            'nome' => 'Tia',
            'tipo' => 'pessoa',
            'guardado_em_conta_id' => (string)$this->ids['conta_carteira'],
        ]);
        $this->assertSame([], $conta->getErrors());
    }

    public function testBancoSoNoTipoBancoEGuardadoSoNaPessoa(): void
    {
        $carteira = $this->cadastrar->criar([
            'nome' => 'Cofrinho',
            'tipo' => 'carteira',
            'banco' => 'inter',
            'guardado_em_conta_id' => (string)$this->ids['conta_bradesco'],
        ]);

        $this->assertNull($this->linha($carteira->id)['banco']);
        $this->assertNull($this->linha($carteira->id)['guardado_em_conta_id']);
        $this->assertArrayHasKey('banco', $this->cadastrar->criar(['nome' => 'X', 'tipo' => 'banco', 'banco' => 'nubank'])->getErrors());
    }

    public function testEditarTrocaNomeEBancoMasNaoOTipo(): void
    {
        $conta = $this->cadastrar->editar($this->ids['conta_inter'], ['nome' => 'Conta nova', 'tipo' => 'pessoa', 'banco' => 'bradesco']);

        $this->assertSame([], $conta->getErrors());
        $linha = $this->linha($this->ids['conta_inter']);
        $this->assertSame(['Conta nova', 'banco', 'bradesco'], [$linha['nome'], $linha['tipo'], $linha['banco']]);
    }

    public function testContaDeOutroPerfilNaoAparece(): void
    {
        $this->expectException(RecordNotFoundException::class);
        $this->cadastrar->editar($this->ids['conta_vr'], ['nome' => 'Invadida']);
    }

    public function testArquivarEReativar(): void
    {
        $this->cadastrar->arquivar($this->ids['conta_carteira']);
        $this->assertSame('2027-01-15 13:00:00', $this->linha($this->ids['conta_carteira'])['arquivada_em']);

        $this->cadastrar->reativar($this->ids['conta_carteira']);
        $this->assertNull($this->linha($this->ids['conta_carteira'])['arquivada_em']);
    }

    public function testSemMovimentacaoApaga(): void
    {
        $this->cadastrar->apagar($this->ids['conta_carteira']);

        $this->assertSame([], $this->linha($this->ids['conta_carteira']));
    }

    /**
     * Com movimentação (linha, dinheiro de pessoa guardado, reserva ou pessoa que guarda ali),
     * a conta não é apagada: só arquivada.
     */
    public function testComMovimentacaoSoArquiva(): void
    {
        (new GravarLancamento(new Date('2027-01-15')))->criar($this->despesa(100, 'inter'));
        $this->inserir('reservas', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $this->ids['conta_carteira'],
            'nome' => 'Reserva de exemplo',
            'valor_centavos' => 100,
        ]);
        $this->conexao->update('contas', ['guardado_em_conta_id' => $this->ids['conta_bradesco']], ['id' => $this->ids['conta_mae']]);

        foreach (['inter', 'carteira', 'bradesco'] as $conta) {
            try {
                $this->cadastrar->apagar($this->ids["conta_$conta"]);
                $this->fail("Apagou a conta $conta, que tem movimentação.");
            } catch (ContaComMovimentacaoException $erro) {
                $this->assertStringContainsString('arquive', $erro->getMessage());
            }
            $this->assertNotSame([], $this->linha($this->ids["conta_$conta"]));
        }
    }

    public function testLinhaGuardadaNaContaTambemImpedeApagar(): void
    {
        (new GravarLancamento(new Date('2027-01-15')))->criar([
            'chave_envio' => self::chave(5),
            'tipo' => 'movimento_terceiro',
            'data' => '2027-01-10',
            'valor_total_centavos' => 100,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 100],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -100, 'guardado_em_conta_id' => $this->ids['conta_carteira']],
            ],
        ]);

        $this->expectException(ContaComMovimentacaoException::class);
        $this->cadastrar->apagar($this->ids['conta_carteira']);
    }
}
