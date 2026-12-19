<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\TestSuite\TestCase;
use Financeiro\Model\Exception\GravacaoForaDaPortaException;

/**
 * Só a Action GravarLancamento grava em lancamentos e linhas_lancamento (HT-07): as Tables
 * recusam o resto. O histórico só recebe inclusão, e a dos lançamentos só pela Action.
 * A trava contra SQL direto nessas tabelas fica em tests/TestCase/Estrutura.
 */
class PortaUnicaTest extends TestCase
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

    public function testTableDeLancamentosRecusaGravarFora(): void
    {
        $lancamentos = $this->fetchTable('Financeiro.Lancamentos');
        $lancamento = $lancamentos->newEntity([
            'chave_envio' => self::chave(),
            'tipo' => 'gasto',
            'data' => '2027-01-10',
            'valor_total_centavos' => 100,
        ]);

        $this->expectException(GravacaoForaDaPortaException::class);
        $lancamentos->save($lancamento);
    }

    public function testTableDeLinhasRecusaGravarEApagarFora(): void
    {
        $lancamento = $this->inserir('lancamentos', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'chave_envio' => self::chave(),
            'tipo' => 'gasto',
            'data' => '2027-01-10',
            'valor_total_centavos' => 100,
        ]);
        $linha = $this->inserir('linhas_lancamento', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'lancamento_id' => $lancamento,
            'conta_id' => $this->ids['conta_inter'],
            'valor_centavos' => -100,
        ]);
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento');
        $entidade = $linhas->get($linha);

        $entidade->set('valor_centavos', -200);
        try {
            $linhas->save($entidade);
            $this->fail('A Table de linhas gravou fora da Action.');
        } catch (GravacaoForaDaPortaException) {
        }
        $this->expectException(GravacaoForaDaPortaException::class);
        $linhas->delete($entidade);
    }

    /**
     * O histórico dos lançamentos só vem da Action; o das outras entidades é livre para incluir.
     */
    public function testHistoricoDeLancamentoSoPelaAction(): void
    {
        $historico = $this->fetchTable('Financeiro.HistoricoAlteracoes');
        $dados = ['entidade_id' => 1, 'acao' => 'criou'];

        $conta = $historico->newEmptyEntity();
        $conta->patch(['entidade' => 'contas'] + $dados, ['guard' => false]);
        $this->assertNotFalse($historico->save($conta));

        $forjado = $historico->newEmptyEntity();
        $forjado->patch(['entidade' => 'lancamentos'] + $dados, ['guard' => false]);
        $this->expectException(GravacaoForaDaPortaException::class);
        $historico->save($forjado);
    }

    public function testHistoricoSoRecebeInclusao(): void
    {
        $id = $this->inserir('historico_alteracoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'entidade' => 'lancamentos',
            'entidade_id' => 1,
            'acao' => 'criou',
        ]);
        $historico = $this->fetchTable('Financeiro.HistoricoAlteracoes');
        $registro = $historico->get($id);

        $registro->set('acao', 'editou');
        try {
            $historico->save($registro);
            $this->fail('O histórico aceitou alteração.');
        } catch (GravacaoForaDaPortaException) {
        }
        $this->expectException(GravacaoForaDaPortaException::class);
        $historico->delete($registro);
    }
}
