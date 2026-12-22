<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\PerfilAberto;
use RuntimeException;

/**
 * A única porta que grava dinheiro (HT-07): recusas, tudo ou nada, versão e histórico.
 * Valores fictícios.
 */
class GravarLancamentoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private GravarLancamento $gravar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->gravar = new GravarLancamento(new Date('2027-01-15'), $this->ids['usuario']);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function assertRecusa(string $mensagem, array $dados): void
    {
        try {
            $this->gravar->criar($dados);
            $this->fail("Gravou o que devia recusar: $mensagem");
        } catch (LancamentoRecusadoException $erro) {
            $this->assertStringContainsString($mensagem, $erro->getMessage());
        }
        $this->assertSame(0, $this->contar('lancamentos'));
    }

    public function testGravaOLancamentoEAsLinhas(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());

        $this->assertSame(1, $lancamento->versao);
        $this->assertSame($this->ids['perfil_pessoal'], $lancamento->perfil_id);
        $this->assertCount(2, $lancamento->linhas);
        $this->assertSame(-8200, $this->saldo('inter'));
    }

    public function testLinhasQueNaoSomamZeroSaoRecusadas(): void
    {
        $dados = $this->despesa();
        $dados['linhas'][1]['valor_centavos'] = -8100;

        $this->assertRecusa('não somam zero', $dados);
    }

    public function testValorQuebradoERecusado(): void
    {
        foreach ([82.0, '8200', 0] as $valor) {
            $dados = $this->despesa();
            $dados['linhas'][0]['valor_centavos'] = $valor;
            $dados['linhas'][1]['valor_centavos'] = is_int($valor) ? -$valor : -8200;

            $this->assertRecusa('centavos inteiros', $dados);
        }
        $dados = $this->despesa();
        $dados['valor_total_centavos'] = 82.0;
        $this->assertRecusa('centavos inteiros', $dados);
    }

    public function testPrecisaDeDuasLinhas(): void
    {
        $dados = $this->despesa();
        $dados['linhas'] = [$dados['linhas'][0]];

        $this->assertRecusa('duas linhas', $dados);
    }

    public function testTipoDesconhecidoERecusado(): void
    {
        $this->assertRecusa('Tipo', ['tipo' => 'presente'] + $this->despesa());
    }

    public function testDataFuturaERecusada(): void
    {
        $this->assertRecusa('data futura', ['data' => '2027-01-16'] + $this->despesa());
    }

    public function testDataDeHojeVale(): void
    {
        $this->gravar->criar(['data' => '2027-01-15'] + $this->despesa());

        $this->assertSame(1, $this->contar('lancamentos'));
    }

    public function testAntesDe2027SoPelaAbertura(): void
    {
        $this->assertRecusa('Abertura', ['data' => '2026-12-31'] + $this->despesa());

        $this->gravar->criar([
            'chave_envio' => self::chave(9),
            'tipo' => 'abertura',
            'data' => '2026-12-31',
            'valor_total_centavos' => 10000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 10000],
                ['conta_id' => $this->ids['conta_patrimonio'], 'valor_centavos' => -10000],
            ],
        ]);
        $this->assertSame(1, $this->contar('lancamentos'));
    }

    /**
     * Compra parcelada feita antes de 2027 (HU-32, passo 4): só as parcelas que faltam, a
     * partir de janeiro/2027.
     *
     * @return array<string, mixed>
     */
    private function compraAntiga(string $competencia = '2027-01-01'): array
    {
        $cartao = $this->ids['conta_cartao'] ??= $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de teste']);

        return [
            'chave_envio' => self::chave(7),
            'tipo' => 'compra_cartao',
            'data' => '2026-10-25',
            'descricao' => 'Geladeira',
            'parcelas' => 12,
            'valor_total_centavos' => 288000,
            'linhas' => [
                ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => 24000, 'competencia' => $competencia, 'parcela' => 12],
                ['conta_id' => $cartao, 'valor_centavos' => -24000, 'parcela' => 12],
            ],
        ];
    }

    public function testCompraAntigaSoComAMarcaDaAbertura(): void
    {
        $this->assertRecusa('Antes de 01/01/2027, só pela Abertura.', $this->compraAntiga());
        $this->assertRecusa('Antes de 01/01/2027, só pela Abertura.', ['data' => '2026-12-31', 'da_abertura' => true] + $this->despesa());

        $compra = $this->gravar->criar(['da_abertura' => true] + $this->compraAntiga());

        $this->assertSame('2026-10-25', $compra->data->format('Y-m-d'));
        $this->assertSame(12, $compra->parcelas);
    }

    public function testParcelaAntigaContaSoDeJaneiroEmDiante(): void
    {
        $this->assertRecusa('As parcelas que faltam contam a partir de janeiro de 2027.', ['da_abertura' => true] + $this->compraAntiga('2026-12-01'));
    }

    public function testCompraAntigaDepoisDaAberturaNaoTemMarca(): void
    {
        $dados = ['da_abertura' => true, 'data' => '2027-01-10'] + $this->compraAntiga();

        $this->assertSame('2027-01-10', $this->gravar->criar($dados)->data->format('Y-m-d'));
    }

    public function testCompraAntigaSeEditaMantendoAData(): void
    {
        $compra = $this->gravar->criar(['da_abertura' => true] + $this->compraAntiga());
        $dados = $this->compraAntiga();
        unset($dados['chave_envio']);
        $dados['descricao'] = 'Geladeira nova';

        $editada = $this->gravar->editar($compra->id, $compra->versao, $dados);

        $this->assertSame('Geladeira nova', $editada->descricao);
        $this->assertSame('2026-10-25', $editada->data->format('Y-m-d'));
        $desfeita = $this->gravar->desfazerEdicao($editada->id, $editada->versao);
        $this->assertSame('Geladeira', $desfeita->descricao);
    }

    public function testAberturaSoAte31DeDezembro(): void
    {
        $this->assertRecusa('A Abertura vai até 31/12/2026.', [
            'chave_envio' => self::chave(9),
            'tipo' => 'abertura',
            'data' => '2027-01-01',
            'valor_total_centavos' => 10000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 10000],
                ['conta_id' => $this->ids['conta_patrimonio'], 'valor_centavos' => -10000],
            ],
        ]);
    }

    public function testEnvioRepetidoERecusado(): void
    {
        $this->gravar->criar($this->despesa());

        $this->expectException(EnvioRepetidoException::class);
        $this->gravar->criar($this->despesa());
    }

    public function testEnvioRepetidoNaoGravaNada(): void
    {
        $this->gravar->criar($this->despesa());
        try {
            $this->gravar->criar($this->despesa(9000));
            $this->fail('Aceitou a mesma chave de envio duas vezes.');
        } catch (EnvioRepetidoException) {
        }

        $this->assertSame(1, $this->contar('lancamentos'));
        $this->assertSame(-8200, $this->saldo('inter'));
    }

    /**
     * Ou grava as duas pontas, ou nenhuma: a gravação da segunda linha falha, e a primeira
     * (e o lançamento) somem junto. A porta fecha mesmo com o erro.
     */
    public function testErroNumaLinhaDesfazTudo(): void
    {
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento');
        $gravadas = 0;
        $linhas->getEventManager()->on('Model.afterSave', function () use (&$gravadas): void {
            if (++$gravadas === 2) {
                throw new RuntimeException('Falha simulada na segunda linha.');
            }
        });

        try {
            $this->gravar->criar($this->despesa());
            $this->fail('A falha na segunda linha não chegou.');
        } catch (RuntimeException $erro) {
            $this->assertSame('Falha simulada na segunda linha.', $erro->getMessage());
        } finally {
            $linhas->getEventManager()->off('Model.afterSave');
        }

        $this->assertSame(2, $gravadas);
        $this->assertSame(0, $this->contar('lancamentos'));
        $this->assertSame(0, $this->contar('linhas_lancamento'));
        $this->assertSame(0, $this->contar('historico_alteracoes'));
        $this->assertFalse(GravarLancamento::portaAberta(), 'A porta ficou aberta depois do erro.');
    }

    /**
     * Conta, categoria e fatura de outro perfil (ou que não existem) são recusadas com mensagem,
     * antes de chegar ao banco.
     */
    public function testReferenciaDeOutroPerfilERecusada(): void
    {
        $dados = $this->despesa();
        $dados['linhas'][1]['conta_id'] = $this->ids['conta_vr'];
        $this->assertRecusa('não encontrada', $dados);

        $dados = $this->despesa();
        $dados['linhas'][0]['categoria_id'] = 999999999;
        $this->assertRecusa('não encontrada', $dados);

        $dados = $this->despesa();
        $dados['linhas'][1]['guardado_em_conta_id'] = $this->ids['conta_vr'];
        $this->assertRecusa('não encontrada', $dados);

        $dados = $this->despesa();
        $dados['linhas'][1]['fatura_id'] = 999999999;
        $this->assertRecusa('não encontrada', $dados);
    }

    public function testParcelaForaDoIntervaloERecusada(): void
    {
        foreach ([0, -1, 256] as $parcela) {
            $dados = $this->despesa();
            $dados['linhas'][1]['parcela'] = $parcela;
            $this->assertRecusa('Parcela', $dados);
        }
    }

    /**
     * À vista, o total digitado é o que entrou numa ponta: um total diferente das linhas não
     * passa (a lista mostraria um valor que não aconteceu).
     */
    public function testTotalQueNaoBateComAsLinhasERecusado(): void
    {
        $this->assertRecusa('não bate', ['valor_total_centavos' => 100] + $this->despesa());
    }

    /**
     * As linhas da pessoa com "guardado em" só dizem de quem é o dinheiro: o total é o que
     * entrou ou saiu nas outras linhas (HU-10). Dinheiro da mãe que vai do banco para a carteira.
     */
    public function testLinhasDeQuemEOdinheiroNaoEntramNoTotal(): void
    {
        $mae = $this->ids['conta_mae'];
        $dados = [
            'chave_envio' => self::chave(9),
            'tipo' => 'movimento_terceiro',
            'data' => '2027-01-10',
            'valor_total_centavos' => 3000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -3000],
                ['conta_id' => $this->ids['conta_carteira'], 'valor_centavos' => 3000],
                ['conta_id' => $mae, 'valor_centavos' => 3000, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
                ['conta_id' => $mae, 'valor_centavos' => -3000, 'guardado_em_conta_id' => $this->ids['conta_carteira']],
            ],
        ];
        $this->assertRecusa('não bate', ['valor_total_centavos' => 6000] + $dados);

        $this->gravar->criar($dados);
        $this->assertSame(3000, $this->saldo('carteira'));
        $this->assertSame(0, $this->saldo('mae'));
    }

    /**
     * Dinheiro dela entregue a ela: só a conta tem linha fora das da pessoa, e ela saiu.
     */
    public function testEntregueAPessoaTotalEOQueSaiu(): void
    {
        $this->gravar->criar([
            'chave_envio' => self::chave(9),
            'tipo' => 'movimento_terceiro',
            'data' => '2027-01-10',
            'valor_total_centavos' => 1000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -1000],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => 1000, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
            ],
        ]);

        $this->assertSame(-1000, $this->saldo('bradesco'));
    }

    public function testValorAcimaDoTetoERecusado(): void
    {
        $teto = Dinheiro::MAXIMO_CENTAVOS;
        $this->assertRecusa('grande demais', $this->despesa($teto + 1));

        $this->gravar->criar($this->despesa($teto));
        $this->assertSame(-$teto, $this->saldo('inter'));
    }

    public function testEditarTrocaAsLinhasESobeAVersao(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());

        $editado = $this->gravar->editar($lancamento->id, 1, $this->despesa(9000, 'bradesco'));

        $this->assertSame(2, $editado->versao);
        $this->assertSame(9000, $editado->valor_total_centavos);
        $this->assertSame(0, $this->saldo('inter'));
        $this->assertSame(-9000, $this->saldo('bradesco'));
        $this->assertSame(2, $this->contar('linhas_lancamento'));
    }

    public function testEdicaoQueNaoSomaZeroNaoMudaNada(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());
        $dados = $this->despesa(9000);
        $dados['linhas'][1]['valor_centavos'] = -8000;

        try {
            $this->gravar->editar($lancamento->id, 1, $dados);
            $this->fail('Editou para linhas que não somam zero.');
        } catch (LancamentoRecusadoException) {
        }

        $this->assertSame(-8200, $this->saldo('inter'));
        $this->assertSame(1, (int)$this->conexao->execute('SELECT versao FROM lancamentos')->fetchColumn(0));
    }

    /**
     * Computador e celular abrem o mesmo lançamento na versão 1: o primeiro salva, o segundo
     * é recusado e pede para atualizar.
     */
    public function testSegundaEdicaoComAMesmaVersaoERecusada(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());
        $this->gravar->editar($lancamento->id, 1, $this->despesa(9000));

        try {
            $this->gravar->editar($lancamento->id, 1, $this->despesa(7000));
            $this->fail('Aceitou a segunda edição com a versão antiga.');
        } catch (LancamentoDesatualizadoException $erro) {
            $this->assertStringContainsString('Atualize', $erro->getMessage());
        }
        $this->assertSame(-9000, $this->saldo('inter'));

        $this->expectException(LancamentoDesatualizadoException::class);
        $this->gravar->excluir($lancamento->id, 1);
    }

    /**
     * Desfazer a exclusão (HU-12): o lançamento volta aos cálculos e o histórico registra.
     */
    public function testRestaurarExcluidoVoltaAosCalculos(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());
        $this->gravar->excluir($lancamento->id, 1);

        $restaurado = $this->gravar->restaurar($lancamento->id, 2);

        $this->assertNull($restaurado->deleted_at);
        $this->assertSame(3, $restaurado->versao);
        $this->assertSame(-8200, $this->saldo('inter'));
        $acoes = $this->conexao->execute('SELECT acao FROM historico_alteracoes ORDER BY id')->fetchAll();
        $this->assertSame(['criou', 'excluiu', 'desfez'], array_column($acoes, 0));
    }

    public function testRestaurarSoOQueFoiExcluido(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());

        $this->expectException(LancamentoRecusadoException::class);
        $this->gravar->restaurar($lancamento->id, 1);
    }

    /**
     * Desfazer a edição (HU-12): volta exatamente ao que era antes, com as mesmas linhas.
     */
    public function testDesfazerEdicaoVoltaAoAnterior(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());
        $this->gravar->editar($lancamento->id, 1, $this->despesa(9000, 'bradesco'));

        $desfeito = $this->gravar->desfazerEdicao($lancamento->id, 2);

        $this->assertSame(3, $desfeito->versao);
        $this->assertSame(8200, $desfeito->valor_total_centavos);
        $this->assertSame(-8200, $this->saldo('inter'));
        $this->assertSame(0, $this->saldo('bradesco'));
        $acoes = $this->conexao->execute('SELECT acao FROM historico_alteracoes ORDER BY id')->fetchAll();
        $this->assertSame(['criou', 'editou', 'desfez'], array_column($acoes, 0));
    }

    public function testDesfazerEdicaoSoDaUltimaVersao(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());

        try {
            $this->gravar->desfazerEdicao($lancamento->id, 1);
            $this->fail('Desfez sem edição.');
        } catch (LancamentoRecusadoException) {
        }

        $this->gravar->editar($lancamento->id, 1, $this->despesa(9000));
        $this->expectException(LancamentoDesatualizadoException::class);
        $this->gravar->desfazerEdicao($lancamento->id, 1);
    }

    public function testExcluirTiraDosCalculosEGuardaOLancamento(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());

        $excluido = $this->gravar->excluir($lancamento->id, 1);

        $this->assertNotNull($excluido->deleted_at);
        $this->assertSame(2, $excluido->versao);
        $this->assertSame(0, $this->saldo('inter'));
        $this->assertSame(1, $this->contar('lancamentos'));
        $this->assertSame(2, $this->contar('linhas_lancamento'));
    }

    /**
     * A hora da exclusão vai para o banco em UTC, como o CURRENT_TIMESTAMP do histórico.
     */
    public function testHoraDaExclusaoNoMesmoFusoDoBanco(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());
        $this->gravar->excluir($lancamento->id, 1);

        $excluido = (string)$this->conexao->execute('SELECT deleted_at FROM lancamentos')->fetchColumn(0);
        $registrado = (string)$this->conexao->execute(
            "SELECT criado_em FROM historico_alteracoes WHERE acao = 'excluiu'",
        )->fetchColumn(0);
        $this->assertLessThan(120, abs(strtotime($excluido) - strtotime($registrado)));

        $agora = new DateTime('2027-01-15 10:30:00');
        $outro = (new GravarLancamento(new Date('2027-01-15'), null, $agora))->criar($this->despesa(100, 'inter', 2));
        $excluido = (new GravarLancamento(new Date('2027-01-15'), null, $agora))->excluir($outro->id, 1);
        $this->assertEquals($agora, $excluido->deleted_at);
        $this->assertSame('2027-01-15 13:30:00', $this->conexao->execute(
            'SELECT deleted_at FROM lancamentos WHERE id = ?',
            [$outro->id],
        )->fetchColumn(0));
    }

    public function testExcluidoNaoSeEdita(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());
        $this->gravar->excluir($lancamento->id, 1);

        $this->expectException(LancamentoRecusadoException::class);
        $this->gravar->editar($lancamento->id, 2, $this->despesa(9000));
    }

    public function testLancamentoDeOutroPerfilNaoAparece(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());
        PerfilAberto::definir($this->ids['perfil_vr']);

        $this->expectException(LancamentoRecusadoException::class);
        $this->gravar->editar($lancamento->id, 1, $this->despesa(9000));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function historico(): array
    {
        $linhas = $this->conexao->execute('SELECT * FROM historico_alteracoes ORDER BY id')->fetchAll('assoc');

        return array_map(fn(array $linha): array => [
            'acao' => $linha['acao'],
            'entidade' => $linha['entidade'],
            'user_id' => (int)$linha['user_id'],
            'perfil_id' => (int)$linha['perfil_id'],
            'antes' => $linha['antes'] === null ? null : json_decode($linha['antes'], true),
            'depois' => $linha['depois'] === null ? null : json_decode($linha['depois'], true),
        ], $linhas);
    }

    public function testHistoricoGuardaAntesEDepois(): void
    {
        $lancamento = $this->gravar->criar($this->despesa());
        $this->gravar->editar($lancamento->id, 1, $this->despesa(9000));
        $this->gravar->excluir($lancamento->id, 2);

        $historico = $this->historico();
        $this->assertSame(['criou', 'editou', 'excluiu'], array_column($historico, 'acao'));
        foreach ($historico as $registro) {
            $this->assertSame('lancamentos', $registro['entidade']);
            $this->assertSame($this->ids['usuario'], $registro['user_id']);
            $this->assertSame($this->ids['perfil_pessoal'], $registro['perfil_id']);
        }
        [$criou, $editou, $excluiu] = $historico;
        $this->assertNull($criou['antes']);
        $this->assertSame(8200, $criou['depois']['valor_total_centavos']);
        $this->assertSame([8200, -8200], array_column($criou['depois']['linhas'], 'valor_centavos'));
        $this->assertSame($criou['depois'], $editou['antes']);
        $this->assertSame([9000, -9000], array_column($editou['depois']['linhas'], 'valor_centavos'));
        $this->assertNull($excluiu['antes']['deleted_at']);
        $this->assertNotNull($excluiu['depois']['deleted_at']);
    }
}
