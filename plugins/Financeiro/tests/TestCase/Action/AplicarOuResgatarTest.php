<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use App\Apoio\Formatador;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\AplicarOuResgatar;
use Financeiro\Action\AtualizarSaldoDoInvestimento;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\InvestimentoRecusadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ListaDeInvestimentos;

/**
 * Aplicar e resgatar (HU-24): o dinheiro vai da conta para a aplicação e volta, sem ser gasto
 * nem receita. Hoje é 14 de maio de 2027.
 * Dados fictícios.
 */
class AplicarOuResgatarTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-05-14';

    private GravarLancamento $gravar;

    private AplicarOuResgatar $acao;

    private int $investimento;

    private int $envio = 20;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $hoje = new Date(self::HOJE);
        $this->gravar = new GravarLancamento($hoje, $this->ids['usuario']);
        $this->acao = new AplicarOuResgatar($this->gravar, $hoje);
        $investimento = (new CadastrarInvestimento($this->gravar, $hoje))->criar([
            'nome' => 'Aplicação de exemplo',
            'banco' => 'inter',
            'tipo' => 'cdb',
            'objetivo_id' => '',
            'resgate' => 'no_dia',
            'vence_em' => '',
            'valor' => '400,00',
            'conta_origem_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-02',
            'chave_envio' => self::chave(7),
        ]);
        $this->investimento = $investimento->id;
        $this->ids['conta_aplicacao'] = $investimento->conta_id;
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function aplicar(int $centavos, string $data = self::HOJE): Lancamento
    {
        return $this->acao->aplicar($this->dados($centavos, $data));
    }

    private function resgatar(int $centavos, string $data = self::HOJE): Lancamento
    {
        return $this->acao->resgatar($this->dados($centavos, $data));
    }

    /**
     * @return array<string, mixed>
     */
    private function dados(int $centavos, string $data): array
    {
        return [
            'chave_envio' => self::chave($this->envio++),
            'valor_centavos' => $centavos,
            'data' => new Date($data),
            'descricao' => null,
            'conta_id' => $this->ids['conta_inter'],
            'investimento_id' => $this->investimento,
        ];
    }

    /**
     * Informa o saldo da aplicação no dia, como o Atualizar saldo.
     */
    private function informar(int $centavos, string $dia = self::HOJE): Lancamento
    {
        $hoje = new Date($dia);

        return (new AtualizarSaldoDoInvestimento(new GravarLancamento($hoje), $hoje))->atualizar('cdb.inter', $centavos, self::chave($this->envio++));
    }

    private function recusa(callable $operacao): string
    {
        try {
            $operacao();
        } catch (LancamentoRecusadoException | InvestimentoRecusadoException $recusado) {
            return $recusado->getMessage();
        }
        $this->fail('Devia ser recusado.');
    }

    public function testAplicarTiraDaContaEPoeNaAplicacao(): void
    {
        $lancamento = $this->aplicar(10000);

        $this->assertSame('aporte', $lancamento->tipo);
        $this->assertCount(2, $lancamento->linhas);
        $this->assertSame([-50000, 50000], [$this->saldo('inter'), $this->saldo('aplicacao')]);
    }

    public function testResgatarDevolveParaAConta(): void
    {
        $lancamento = $this->resgatar(10000);

        $this->assertSame('resgate', $lancamento->tipo);
        $this->assertCount(2, $lancamento->linhas);
        $this->assertSame([-30000, 30000], [$this->saldo('inter'), $this->saldo('aplicacao')]);
    }

    /**
     * O banco descontou algo ao pagar: resgata o que caiu na conta e informa o saldo que sobrou.
     */
    public function testSobraDoResgateSaiAtualizandoOSaldo(): void
    {
        $this->resgatar(39000);
        $sobra = $this->informar(0);

        $this->assertSame([-1000, 0], [$this->saldo('inter'), $this->saldo('aplicacao')]);
        $this->assertSame('rendimento', $sobra->tipo);
    }

    public function testResgateMaiorQueOSaldoERecusado(): void
    {
        $this->assertSame(
            sprintf('Maior que o saldo: %s nesta aplicação. Se o banco mostra mais, atualize o saldo antes.', Formatador::formatarMoeda(40000)),
            $this->recusa(fn() => $this->resgatar(40001)),
        );
    }

    public function testResgateComDataAntigaUsaOSaldoDaqueleDia(): void
    {
        $this->aplicar(60000, '2027-05-12');

        $this->assertStringContainsString(Formatador::formatarMoeda(40000), $this->recusa(fn() => $this->resgatar(50000, '2027-05-10')));
        $this->resgatar(50000, '2027-05-12');
        $this->assertSame(50000, $this->saldo('aplicacao'));
        // Antes da primeira aplicação não havia nada para resgatar.
        $this->assertStringContainsString(Formatador::formatarMoeda(0), $this->recusa(fn() => $this->resgatar(100, '2027-05-01')));
    }

    public function testDataAntesDoUltimoSaldoERecusadaENoMesmoDiaVale(): void
    {
        $this->informar(41000, '2027-05-10');
        $mensagem = 'Já tem um saldo informado em 10 de maio: use essa data ou uma depois.';

        $this->assertSame($mensagem, $this->recusa(fn() => $this->aplicar(1000, '2027-05-09')));
        $this->assertSame($mensagem, $this->recusa(fn() => $this->resgatar(1000, '2027-05-09')));
        $this->aplicar(1000, '2027-05-10');
        $this->assertSame(42000, $this->saldo('aplicacao'));
    }

    public function testArquivadaERecusadaEDeOutroPerfilNaoExiste(): void
    {
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-13 10:00:00'], ['id' => $this->ids['conta_aplicacao']]);
        $this->assertSame('Reative a aplicação antes de aplicar ou resgatar.', $this->recusa(fn() => $this->aplicar(1000)));

        $this->conexao->update('investimentos', ['excluida_em' => '2027-05-13 10:00:00'], ['id' => $this->investimento]);
        $this->expectException(RecordNotFoundException::class);
        $this->aplicar(1000);
    }

    public function testEnvioRepetidoNaoGravaDeNovo(): void
    {
        $dados = $this->dados(1000, self::HOJE);
        $this->acao->aplicar($dados);

        try {
            $this->acao->aplicar($dados);
            $this->fail('Devia recusar o envio repetido.');
        } catch (EnvioRepetidoException) {
            $this->assertSame(41000, $this->saldo('aplicacao'));
        }
    }

    public function testExcluirDevolveOsDoisSaldos(): void
    {
        $resgate = $this->resgatar(30000, self::HOJE, 1200);

        $this->acao->excluir($resgate->id, $resgate->versao);

        $this->assertSame([-40000, 40000], [$this->saldo('inter'), $this->saldo('aplicacao')]);
        $this->acao->conferirRestauracao($this->recarregar($resgate));
    }

    private function recarregar(Lancamento $lancamento): Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento */
        return $this->getTableLocator()->get('Financeiro.Lancamentos')->get($lancamento->id);
    }

    public function testExcluirAplicacaoJaResgatadaERecusado(): void
    {
        $aporte = $this->aplicar(10000, '2027-05-12');
        $this->resgatar(45000);

        $this->assertSame(
            'Tem um resgate depois desta aplicação: exclua o resgate antes.',
            $this->recusa(fn() => $this->acao->excluir($aporte->id, $aporte->versao)),
        );
        $this->assertSame(5000, $this->saldo('aplicacao'));
    }

    public function testExcluirComSaldoInformadoDepoisERecusado(): void
    {
        $aporte = $this->aplicar(10000, '2027-05-12');
        $this->informar(51000);

        $this->assertSame(
            'Já tem um saldo informado depois, em 14 de maio: exclua esse saldo na tela do investimento antes.',
            $this->recusa(fn() => $this->acao->excluir($aporte->id, $aporte->versao)),
        );
        // O que veio depois do saldo sai normalmente.
        $depois = $this->aplicar(2000);
        $this->acao->excluir($depois->id, $depois->versao);
        $this->assertSame(51000, $this->saldo('aplicacao'));
    }

    public function testDesfazerAExclusaoQueDeixariaASaldoNegativoERecusado(): void
    {
        $resgate = $this->resgatar(30000);
        $this->acao->excluir($resgate->id, $resgate->versao);
        $this->resgatar(35000);

        $this->assertSame(
            'O saldo da aplicação já não cobre este resgate: não dá mais para desfazer.',
            $this->recusa(fn() => $this->acao->conferirRestauracao($this->recarregar($resgate))),
        );
    }

    public function testDesfazerAExclusaoComSaldoInformadoDepoisERecusado(): void
    {
        $aporte = $this->aplicar(10000);
        $this->acao->excluir($aporte->id, $aporte->versao);
        $this->informar(41000);

        $this->assertSame(
            'Já tem um saldo informado depois: não dá mais para desfazer.',
            $this->recusa(fn() => $this->acao->conferirRestauracao($this->recarregar($aporte))),
        );
    }

    /**
     * O resgate volta para a posição dele no dia: o saldo não pode ficar negativo no meio.
     */
    public function testDesfazerAExclusaoOlhaAOrdemDoDia(): void
    {
        $resgate = $this->resgatar(40000);
        $this->acao->excluir($resgate->id, $resgate->versao);
        $this->resgatar(35000);
        $this->aplicar(35000);

        $this->assertStringContainsString('já não cobre este resgate', $this->recusa(fn() => $this->acao->conferirRestauracao($this->recarregar($resgate))));
    }

    public function testDesfazerAExclusaoDeUmSaldo(): void
    {
        $hoje = new Date(self::HOJE);
        $atualizar = new AtualizarSaldoDoInvestimento($this->gravar, $hoje);
        $saldo = $this->informar(41000);
        $this->resgatar(10000);
        $atualizar->excluir($this->investimento, $saldo->id);

        // Com um resgate depois, o rendimento ainda volta.
        $atualizar->conferirDesfazer($this->recarregar($saldo), 'restaurar');

        // Com um aporte de antes do saldo, não: ele já podia estar no saldo informado.
        $this->aplicar(1000, '2027-05-13');
        $this->assertSame(
            'Já tem um lançamento de antes deste saldo: não dá mais para desfazer.',
            $this->recusa(fn() => $atualizar->conferirDesfazer($this->recarregar($saldo), 'restaurar')),
        );
    }

    public function testValorMuitoAltoNaoQuebraAsTelas(): void
    {
        $this->resgatar(10000);
        $this->aplicar(5_000_000_000, '2027-05-05');

        $detalhe = (new ListaDeInvestimentos())->detalhe($this->investimento, new Date(self::HOJE));
        $this->assertSame([5_000_030_000, 5_000_030_000], [$detalhe['saldo'], $detalhe['aplicado']]);
    }

    public function testArquivadaNaoExcluiNemDesfaz(): void
    {
        $resgate = $this->resgatar(40000);
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-14 10:00:00'], ['id' => $this->ids['conta_aplicacao']]);

        $this->assertSame('Reative a aplicação antes de excluir.', $this->recusa(fn() => $this->acao->excluir($resgate->id, $resgate->versao)));
    }

    /**
     * O saldo informado (HU-23) não sai se o resgate de depois contou com ele.
     */
    public function testSaldoInformadoAntesDeUmResgateTotalNaoSeExclui(): void
    {
        $saldo = $this->informar(41000);
        $this->resgatar(41000);
        $hoje = new Date(self::HOJE);

        $this->assertSame(
            'Tem um resgate depois deste saldo: exclua o resgate antes.',
            $this->recusa(fn() => (new AtualizarSaldoDoInvestimento($this->gravar, $hoje))->excluir($this->investimento, $saldo->id)),
        );
        $this->assertSame(0, (new ListaDeInvestimentos())->detalhe($this->investimento, $hoje)['aplicado']);
    }

    /**
     * HU-36 (A2): editar a aplicação muda o valor e a conta; a conta antiga recebe de volta.
     *
     * @return array<string, mixed>
     */
    private function edicao(int $centavos, string $data = self::HOJE, ?int $conta = null): array
    {
        return [
            'valor_centavos' => $centavos,
            'data' => new Date($data),
            'descricao' => 'Editada',
            'conta_id' => $conta ?? $this->ids['conta_inter'],
        ];
    }

    private function saldoDaAplicacao(): int
    {
        return (new ListaDeInvestimentos())->detalhe($this->investimento, new Date(self::HOJE))['saldo'];
    }

    public function testEditarAplicacaoMudaOValorEAConta(): void
    {
        $aporte = $this->aplicar(10000, '2027-05-12');

        $editado = $this->acao->editar($aporte->id, 1, $this->edicao(15000, '2027-05-13', $this->ids['conta_bradesco']));

        $this->assertSame('aporte', $editado->tipo);
        $this->assertSame(-40000, $this->saldo('inter'));
        $this->assertSame(-15000, $this->saldo('bradesco'));
        $this->assertSame(55000, $this->saldoDaAplicacao());
    }

    public function testEditarAplicacaoQueDeixariaUmResgateSemSaldoERecusado(): void
    {
        $aporte = $this->aplicar(10000, '2027-05-12');
        $this->resgatar(45000);

        $this->assertSame(
            'Com este valor, um resgate de depois fica maior que o saldo: mude ou exclua o resgate antes.',
            $this->recusa(fn() => $this->acao->editar($aporte->id, 1, $this->edicao(4000, '2027-05-12'))),
        );
        $this->assertSame(5000, $this->saldoDaAplicacao());
        $this->assertSame(10000, $this->recarregar($aporte)->valor_total_centavos);
        $this->assertNull($this->recarregar($aporte)->deleted_at);
    }

    public function testEditarComSaldoInformadoDepoisERecusado(): void
    {
        $aporte = $this->aplicar(10000, '2027-05-10');
        $this->informar(51000);

        $this->assertSame(
            'Já tem um saldo informado depois, em 14 de maio: exclua esse saldo na tela do investimento antes.',
            $this->recusa(fn() => $this->acao->editar($aporte->id, 1, $this->edicao(12000, '2027-05-10'))),
        );
    }

    public function testEditarResgateVaiAteOSaldoSemEle(): void
    {
        $resgate = $this->resgatar(10000);

        $this->assertStringStartsWith(
            'Maior que o saldo: R$ 400,00 nesta aplicação.',
            $this->recusa(fn() => $this->acao->editar($resgate->id, 1, $this->edicao(40001))),
        );
        $this->acao->editar($resgate->id, 1, $this->edicao(40000));
        $this->assertSame(0, $this->saldoDaAplicacao());
    }

    public function testDesfazerAEdicaoQueDeixariaUmResgateSemSaldoERecusado(): void
    {
        $aporte = $this->aplicar(10000, '2027-05-12');
        $this->acao->editar($aporte->id, 1, $this->edicao(20000, '2027-05-12'));
        $this->resgatar(55000);

        $this->assertSame(
            'Com este valor, um resgate de depois fica maior que o saldo: mude ou exclua o resgate antes.',
            $this->recusa(fn() => $this->acao->desfazerEdicao($aporte->id, 2)),
        );
        $this->assertSame(20000, $this->recarregar($aporte)->valor_total_centavos);
    }

    public function testDesfazerAEdicaoVolta(): void
    {
        $aporte = $this->aplicar(10000, '2027-05-12');
        $this->acao->editar($aporte->id, 1, $this->edicao(20000, '2027-05-12'));

        $this->acao->desfazerEdicao($aporte->id, 2);

        $this->assertSame(50000, $this->saldoDaAplicacao());
    }
}
