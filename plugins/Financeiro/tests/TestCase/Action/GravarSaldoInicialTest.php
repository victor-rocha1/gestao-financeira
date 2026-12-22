<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarAbertura;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\GravarSaldoInicial;
use Financeiro\Model\PerfilAberto;

/**
 * Saldo inicial de um perfil de uma conta só (HU-33 F1): o saldo de 31/12/2026 contra o
 * patrimônio inicial, o separado para impostos como reserva e o perfil já começado.
 * Valores fictícios.
 */
class GravarSaldoInicialTest extends TestCase
{
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->ids['conta_patrimonio_vr'] = $this->inserir('contas', [
            'perfil_id' => $this->ids['perfil_vr'],
            'tipo' => 'patrimonio_inicial',
            'nome' => 'Patrimônio inicial',
        ]);
        PerfilAberto::definir($this->ids['perfil_vr']);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function acao(): GravarSaldoInicial
    {
        return new GravarSaldoInicial(new GravarAbertura(new GravarLancamento(new Date('2026-12-20'), $this->ids['usuario'])));
    }

    private function concluida(): bool
    {
        return $this->conexao->execute('SELECT abertura_concluida_em FROM perfis WHERE id = ?', [$this->ids['perfil_vr']])
            ->fetch('assoc')['abertura_concluida_em'] !== null;
    }

    /**
     * @return list<array{nome: string, conta_id: int, valor_centavos: int}>
     */
    private function reservas(): array
    {
        return array_map(
            fn(array $linha): array => ['nome' => $linha[0], 'conta_id' => (int)$linha[1], 'valor_centavos' => (int)$linha[2]],
            $this->conexao->execute(
                'SELECT nome, conta_id, valor_centavos FROM reservas WHERE perfil_id = ? AND encerrada_em IS NULL',
                [$this->ids['perfil_vr']],
            )->fetchAll(),
        );
    }

    public function testSaldoEntraContraOPatrimonioEOsImpostosFicamSeparados(): void
    {
        $this->acao()->gravar(150000, 30000, 'Conta da empresa nova');

        $this->assertSame(150000, $this->saldo('vr'));
        $this->assertSame(-150000, $this->saldo('patrimonio_vr'));
        $this->assertSame([['nome' => 'Impostos', 'conta_id' => $this->ids['conta_vr'], 'valor_centavos' => 30000]], $this->reservas());
        $this->assertTrue($this->concluida());
        // Não é receita: o lançamento é de Abertura e não tem linha de categoria.
        $this->assertSame(0, (int)$this->conexao->execute(
            "SELECT COUNT(*) FROM linhas_lancamento l JOIN lancamentos x ON x.id = l.lancamento_id
             WHERE x.perfil_id = ? AND (l.categoria_id IS NOT NULL OR x.tipo <> 'abertura')",
            [$this->ids['perfil_vr']],
        )->fetchColumn(0));
    }

    public function testZeroComecaSemLancamentoESemReserva(): void
    {
        $this->acao()->gravar(0, 0, 'Conta da empresa nova');

        $this->assertSame(0, $this->saldo('vr'));
        $this->assertSame([], $this->reservas());
        $this->assertTrue($this->concluida());
    }

    public function testSemContaNoBancoCriaAContaComONomeDado(): void
    {
        $this->conexao->delete('contas', ['id' => $this->ids['conta_vr']]);

        $this->acao()->gravar(50000, 0, 'Conta da empresa nova');

        $conta = $this->conexao->execute(
            "SELECT id, nome FROM contas WHERE perfil_id = ? AND tipo = 'banco'",
            [$this->ids['perfil_vr']],
        )->fetchAll('assoc');
        $this->assertCount(1, $conta);
        $this->assertSame('Conta da empresa nova', $conta[0]['nome']);
        $this->ids['conta_nova'] = (int)$conta[0]['id'];
        $this->assertSame(50000, $this->saldo('nova'));
    }

    public function testImpostosMaiorQueOSaldoERecusadoSemGravarNada(): void
    {
        try {
            $this->acao()->gravar(10000, 10001, 'Conta da empresa nova');
            $this->fail('Deveria recusar.');
        } catch (LancamentoRecusadoException $recusado) {
            $this->assertSame('O separado para impostos não pode passar do saldo.', $recusado->getMessage());
        }
        $this->assertSame(0, $this->saldo('vr'));
        $this->assertSame([], $this->reservas());
        $this->assertFalse($this->concluida());
    }

    public function testValorNegativoERecusado(): void
    {
        $this->expectException(LancamentoRecusadoException::class);

        $this->acao()->gravar(-1, 0, 'Conta da empresa nova');
    }

    public function testDepoisDeComecarNaoGravaDeNovo(): void
    {
        $this->acao()->gravar(10000, 0, 'Conta da empresa nova');

        $this->expectException(LancamentoRecusadoException::class);
        $this->acao()->gravar(20000, 0, 'Conta da empresa nova');
    }

    public function testNaoMexeNoOutroPerfil(): void
    {
        $this->acao()->gravar(10000, 1000, 'Conta da empresa nova');

        $this->assertSame(0, $this->saldo('patrimonio'));
        $this->assertNull($this->conexao->execute('SELECT abertura_concluida_em FROM perfis WHERE id = ?', [$this->ids['perfil_pessoal']])->fetch('assoc')['abertura_concluida_em']);
    }
}
