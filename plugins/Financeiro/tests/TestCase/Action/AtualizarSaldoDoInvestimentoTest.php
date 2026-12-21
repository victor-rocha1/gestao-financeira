<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\AtualizarSaldoDoInvestimento;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\InvestimentoRecusadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\Entity\Investimento;

/**
 * Atualizar o saldo de um investimento (HU-23): a diferença para o saldo de agora entra como
 * rendimento, positivo ou negativo, nunca como receita. Só o último saldo se exclui. Dados
 * fictícios.
 */
class AtualizarSaldoDoInvestimentoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-05-14';

    /**
     * A categoria da aplicação de exemplo: CDB no Inter.
     */
    private const CDB = 'cdb.inter';

    private AtualizarSaldoDoInvestimento $atualizar;

    private int $investimento;

    private int $conta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->atualizar = $this->nova();
        $investimento = $this->cadastrar('1.000,00', 7);
        $this->investimento = $investimento->id;
        $this->conta = $investimento->conta_id;
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function nova(string $hoje = self::HOJE): AtualizarSaldoDoInvestimento
    {
        $dia = new Date($hoje);

        return new AtualizarSaldoDoInvestimento(new GravarLancamento($dia, $this->ids['usuario']), $dia);
    }

    private function cadastrar(string $valor, int $chave, string $nome = 'Aplicação de exemplo', string $tipo = 'cdb'): Investimento
    {
        $hoje = new Date(self::HOJE);
        $investimento = (new CadastrarInvestimento(new GravarLancamento($hoje, $this->ids['usuario']), $hoje))->criar([
            'nome' => $nome,
            'banco' => 'inter',
            'tipo' => $tipo,
            'objetivo_id' => '',
            'resgate' => 'no_dia',
            'vence_em' => '',
            'valor' => $valor,
            'conta_origem_id' => $valor === '' ? '' : (string)$this->ids['conta_inter'],
            'data' => $valor === '' ? '' : '2027-05-02',
            'chave_envio' => self::chave($chave),
        ]);
        $this->assertSame([], $investimento->getErrors());

        return $investimento;
    }

    private function saldoDaAplicacao(?int $conta = null): int
    {
        return (int)$this->conexao->execute(
            'SELECT COALESCE(SUM(l.valor_centavos), 0) FROM linhas_lancamento l
             JOIN lancamentos x ON x.id = l.lancamento_id AND x.deleted_at IS NULL
             WHERE l.conta_id = ?',
            [$conta ?? $this->conta],
        )->fetchColumn(0);
    }

    public function testADiferencaEntraComoRendimentoNaCategoriaDeRendimentos(): void
    {
        $lancamento = $this->atualizar->atualizar(self::CDB, 105600, self::chave(20));

        $this->assertSame('rendimento', $lancamento->tipo);
        $this->assertSame('2027-05-14', $lancamento->data->format('Y-m-d'));
        $this->assertSame(5600, $lancamento->valor_total_centavos);
        $this->assertSame(105600, $this->saldoDaAplicacao());
        $categoria = $this->conexao->execute(
            'SELECT c.grupo, c.nome, l.valor_centavos, l.competencia FROM linhas_lancamento l
             JOIN categorias c ON c.id = l.categoria_id WHERE l.lancamento_id = ?',
            [$lancamento->id],
        )->fetch('assoc');
        $this->assertSame('rendimento', $categoria['grupo']);
        $this->assertSame(AtualizarSaldoDoInvestimento::CATEGORIA, $categoria['nome']);
        $this->assertSame(-5600, (int)$categoria['valor_centavos']);
        $this->assertSame('2027-05-01', $categoria['competencia']);
        $this->assertSame(0, (int)$this->conexao->execute(
            "SELECT COUNT(*) FROM lancamentos WHERE tipo = 'receita'",
        )->fetchColumn(0));
    }

    public function testSaldoMenorEntraComoRendimentoNegativo(): void
    {
        $lancamento = $this->atualizar->atualizar(self::CDB, 98000, self::chave(20));

        $this->assertSame('rendimento', $lancamento->tipo);
        $this->assertSame(2000, $lancamento->valor_total_centavos);
        $this->assertSame(98000, $this->saldoDaAplicacao());
    }

    public function testUsaACategoriaDeRendimentoQueJaExisteEnaoCriaOutra(): void
    {
        $existente = $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'grupo' => 'rendimento',
            'nome' => 'Rendimento de exemplo',
        ]);
        $this->atualizar->atualizar(self::CDB, 101000, self::chave(20));
        $this->atualizar->atualizar(self::CDB, 102000, self::chave(21));

        $this->assertSame(
            [$existente, $existente],
            array_map('intval', array_column($this->conexao->execute(
                'SELECT categoria_id FROM linhas_lancamento WHERE categoria_id IS NOT NULL ORDER BY id',
            )->fetchAll('assoc'), 'categoria_id')),
        );
        $this->assertSame(1, (int)$this->conexao->execute(
            "SELECT COUNT(*) FROM categorias WHERE grupo = 'rendimento'",
        )->fetchColumn(0));
    }

    public function testMesmoSaldoDeAgoraERecusado(): void
    {
        $this->expectException(InvestimentoRecusadoException::class);
        $this->expectExceptionMessage('É o mesmo saldo de agora');
        $this->atualizar->atualizar(self::CDB, 100000, self::chave(20));
    }

    public function testSemDinheiroAplicadoERecusado(): void
    {
        $this->cadastrar('', 8, 'Aplicação vazia', 'viagens');

        $this->expectException(InvestimentoRecusadoException::class);
        $this->expectExceptionMessage('Nenhuma aplicação ativa com dinheiro nesta categoria');
        $this->atualizar->atualizar('viagens.inter', 5000, self::chave(20));
    }

    public function testArquivadaERecusada(): void
    {
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-10 10:00:00'], ['id' => $this->conta]);

        $this->expectException(InvestimentoRecusadoException::class);
        $this->expectExceptionMessage('Nenhuma aplicação ativa com dinheiro nesta categoria');
        $this->atualizar->atualizar(self::CDB, 101000, self::chave(20));
    }

    public function testArquivadaNaoExcluiSaldo(): void
    {
        $ultimo = $this->atualizar->atualizar(self::CDB, 101000, self::chave(20));
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-14 10:00:00'], ['id' => $this->conta]);

        $this->expectException(InvestimentoRecusadoException::class);
        $this->expectExceptionMessage('Reative a aplicação antes de excluir um saldo.');
        try {
            $this->atualizar->excluir($this->investimento, $ultimo->id);
        } finally {
            $this->assertSame(101000, $this->saldoDaAplicacao());
        }
    }

    public function testRecusadoNaoDeixaACategoriaCriada(): void
    {
        // Antes de 2027 a GravarLancamento recusa: a categoria nova sai junto.
        $this->expectException(LancamentoRecusadoException::class);
        try {
            $this->nova('2026-12-20')->atualizar(self::CDB, 101000, self::chave(20));
        } finally {
            $this->assertSame(0, (int)$this->conexao->execute(
                "SELECT COUNT(*) FROM categorias WHERE grupo = 'rendimento'",
            )->fetchColumn(0));
        }
    }

    public function testExcluidaNaoEntraNaCategoria(): void
    {
        $this->conexao->update('investimentos', ['excluida_em' => '2027-05-10 10:00:00'], ['id' => $this->investimento]);

        $this->expectException(InvestimentoRecusadoException::class);
        $this->atualizar->atualizar(self::CDB, 101000, self::chave(20));
    }

    public function testExcluirSaldoDeExcluidaOuDeOutroPerfilNaoEncontra(): void
    {
        $ultimo = $this->atualizar->atualizar(self::CDB, 101000, self::chave(20));
        $this->conexao->update('investimentos', ['excluida_em' => '2027-05-10 10:00:00'], ['id' => $this->investimento]);

        $this->expectException(RecordNotFoundException::class);
        $this->atualizar->excluir($this->investimento, $ultimo->id);
    }

    public function testComDuasAplicacoesNaCategoriaReparteOQueRendeuPeloSaldo(): void
    {
        // 1.000 + 3.000 na mesma categoria: o rendimento de 40,00 vai 10,00 + 30,00.
        $outra = $this->cadastrar('3.000,00', 9, 'Outra aplicação');

        $lancamento = $this->atualizar->atualizar(self::CDB, 404000, self::chave(20));

        $this->assertSame(4000, $lancamento->valor_total_centavos);
        $this->assertSame('CDB', $lancamento->descricao);
        $this->assertSame(101000, $this->saldoDaAplicacao());
        $this->assertSame(303000, $this->saldoDaAplicacao($outra->conta_id));
    }

    public function testExcluirUmaAplicacaoTiraSoAParteDelaEDesfazDevolve(): void
    {
        $outra = $this->cadastrar('3.000,00', 9, 'Outra aplicação');
        $lancamento = $this->atualizar->atualizar(self::CDB, 404000, self::chave(20));
        $hoje = new Date(self::HOJE);
        $cadastrar = new CadastrarInvestimento(new GravarLancamento($hoje, $this->ids['usuario']), $hoje);

        $cadastrar->excluir($outra->id);

        $this->assertSame(101000, $this->saldoDaAplicacao());
        $this->assertSame(0, $this->saldoDaAplicacao($outra->conta_id));
        $total = fn(): int => (int)$this->conexao->execute('SELECT valor_total_centavos FROM lancamentos WHERE id = ?', [$lancamento->id])->fetchColumn(0);
        $this->assertSame(1000, $total());

        $cadastrar->restaurar($outra->id);

        $this->assertSame(101000, $this->saldoDaAplicacao());
        $this->assertSame(303000, $this->saldoDaAplicacao($outra->conta_id));
        $this->assertSame(4000, $total());
    }

    public function testDesfazerDeUmaExclusaoAntigaNaoMexeNaParteDaOutra(): void
    {
        $segunda = $this->cadastrar('3.000,00', 9, 'Segunda aplicação');
        $terceira = $this->cadastrar('4.000,00', 10, 'Terceira aplicação');
        $this->atualizar->atualizar(self::CDB, 808000, self::chave(20));
        $hoje = new Date(self::HOJE);
        $cadastrar = new CadastrarInvestimento(new GravarLancamento($hoje, $this->ids['usuario']), $hoje);
        $cadastrar->excluir($segunda->id);
        $cadastrar->excluir($terceira->id);

        try {
            $cadastrar->restaurar($segunda->id);
            $this->fail('O rendimento repartido mudou depois: o Desfazer devia ser recusado.');
        } catch (InvestimentoRecusadoException $recusado) {
            $this->assertStringContainsString('não dá mais para desfazer', $recusado->getMessage());
        }

        $this->assertSame(0, $this->saldoDaAplicacao($segunda->conta_id));
        $this->assertSame(0, $this->saldoDaAplicacao($terceira->conta_id));
        // O da última exclusão continua valendo.
        $cadastrar->restaurar($terceira->id);
        $this->assertSame(404000, $this->saldoDaAplicacao($terceira->conta_id));
    }

    public function testSaldoDeDuasAplicacoesSoSaiSeForOUltimoDasDuas(): void
    {
        $outra = $this->cadastrar('3.000,00', 9, 'Outra aplicação');
        $dasDuas = $this->atualizar->atualizar(self::CDB, 404000, self::chave(20));
        // A outra muda de categoria e ganha um saldo novo só dela.
        $this->conexao->update('investimentos', ['tipo' => 'viagens'], ['id' => $outra->id]);
        $this->atualizar->atualizar('viagens.inter', 305000, self::chave(21));

        $this->expectException(InvestimentoRecusadoException::class);
        $this->expectExceptionMessage('Só dá para excluir o último saldo informado');
        $this->atualizar->excluir($this->investimento, $dasDuas->id);
    }

    public function testSaldoMuitoAltoReparteSemQuebrar(): void
    {
        $outra = $this->cadastrar('30.000.000,00', 9, 'Outra aplicação');

        $this->atualizar->atualizar(self::CDB, 9_999_999_999_999, self::chave(20));

        $this->assertSame(9_999_999_999_999, $this->saldoDaAplicacao() + $this->saldoDaAplicacao($outra->conta_id));
    }

    public function testCadaCategoriaTemOSaldoDela(): void
    {
        $viagem = $this->cadastrar('500,00', 9, 'Viagem de exemplo', 'viagens');

        $this->atualizar->atualizar('viagens.inter', 51000, self::chave(20));

        $this->assertSame(51000, $this->saldoDaAplicacao($viagem->conta_id));
        $this->assertSame(100000, $this->saldoDaAplicacao());
    }

    public function testEnvioRepetidoNaoGravaDuasVezes(): void
    {
        $this->atualizar->atualizar(self::CDB, 101000, self::chave(20));

        $this->expectException(EnvioRepetidoException::class);
        try {
            $this->atualizar->atualizar(self::CDB, 102000, self::chave(20));
        } finally {
            $this->assertSame(101000, $this->saldoDaAplicacao());
        }
    }

    public function testExcluiOUltimoSaldoEOSaldoVoltaAoDeAntes(): void
    {
        $this->atualizar->atualizar(self::CDB, 101000, self::chave(20));
        $ultimo = $this->atualizar->atualizar(self::CDB, 102500, self::chave(21));

        $excluido = $this->atualizar->excluir($this->investimento, $ultimo->id);

        $this->assertNotNull($excluido->deleted_at);
        $this->assertSame(101000, $this->saldoDaAplicacao());
    }

    public function testSoOUltimoSaldoSeExclui(): void
    {
        $primeiro = $this->atualizar->atualizar(self::CDB, 101000, self::chave(20));
        $this->atualizar->atualizar(self::CDB, 102500, self::chave(21));

        $this->expectException(InvestimentoRecusadoException::class);
        $this->expectExceptionMessage('Só dá para excluir o último saldo informado');
        $this->atualizar->excluir($this->investimento, $primeiro->id);
    }

    public function testNaoExcluiLancamentoQueNaoESaldoDestaAplicacao(): void
    {
        $outra = $this->cadastrar('500,00', 9, 'Outra aplicação', 'viagens');
        $daOutra = $this->atualizar->atualizar('viagens.inter', 51000, self::chave(20));

        $this->expectException(InvestimentoRecusadoException::class);
        try {
            $this->atualizar->excluir($this->investimento, $daOutra->id);
        } finally {
            $this->assertSame(51000, $this->saldoDaAplicacao($outra->conta_id));
        }
    }
}
