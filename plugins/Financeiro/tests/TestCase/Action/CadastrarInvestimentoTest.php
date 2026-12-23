<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\Exception\InvestimentoRecusadoException;
use Financeiro\Action\GravarLancamento;

/**
 * Cadastro de investimento (HU-21): a conta do tipo investimento e a linha de investimentos,
 * gravadas juntas, com a aplicação inicial saindo de uma conta. Dados fictícios.
 */
class CadastrarInvestimentoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-03-15';

    private CadastrarInvestimento $cadastrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->ids['objetivo_reserva'] = $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'grupo' => 'objetivo',
            'nome' => 'Objetivo de exemplo',
        ]);
        $this->cadastrar = $this->nova();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function nova(): CadastrarInvestimento
    {
        $hoje = new Date(self::HOJE);

        return new CadastrarInvestimento(new GravarLancamento($hoje, $this->ids['usuario']), $hoje);
    }

    /**
     * @return array<string, mixed>
     */
    private function dados(array $troca = []): array
    {
        return $troca + [
            'nome' => 'Aplicação de exemplo',
            'banco' => 'inter',
            'tipo' => 'cdb',
            'objetivo_id' => (string)$this->ids['objetivo_reserva'],
            'resgate' => 'no_dia',
            'vence_em' => '',
            'valor' => '1.000,00',
            'conta_origem_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-03-10',
            'chave_envio' => self::chave(7),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function linha(int $id): array
    {
        return $this->conexao->execute(
            'SELECT i.*, c.nome, c.tipo AS tipo_da_conta, c.banco, c.arquivada_em, c.entra_no_livre
             FROM investimentos i JOIN contas c ON c.id = i.conta_id WHERE i.id = ?',
            [$id],
        )->fetch('assoc') ?: [];
    }

    private function saldoDaConta(int $conta): int
    {
        return (int)$this->conexao->execute(
            'SELECT COALESCE(SUM(l.valor_centavos), 0) FROM linhas_lancamento l
             JOIN lancamentos x ON x.id = l.lancamento_id AND x.deleted_at IS NULL
             WHERE l.conta_id = ?',
            [$conta],
        )->fetchColumn(0);
    }

    public function testCadastraComOsDadosEAAplicacaoSaindoDaConta(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['vence_em' => '2029-01-02', 'resgate' => 'no_vencimento']));

        $this->assertSame([], $investimento->getErrors());
        $linha = $this->linha($investimento->id);
        $this->assertSame('Aplicação de exemplo', $linha['nome']);
        $this->assertSame('investimento', $linha['tipo_da_conta']);
        $this->assertSame('inter', $linha['banco']);
        $this->assertSame('cdb', $linha['tipo']);
        $this->assertSame('no_vencimento', $linha['resgate']);
        $this->assertSame('2029-01-02', $linha['vence_em']);
        $this->assertSame($this->ids['objetivo_reserva'], (int)$linha['objetivo_id']);
        $this->assertSame(0, (int)$linha['entra_no_livre']);
        $this->assertSame(100000, $this->saldoDaConta((int)$linha['conta_id']));
        $this->assertSame(-100000, $this->saldo('inter'));
        $aporte = $this->conexao->execute(
            'SELECT tipo, data, valor_total_centavos FROM lancamentos WHERE chave_envio = ?',
            [self::chave(7)],
        )->fetch('assoc');
        $this->assertSame(['tipo' => 'aporte', 'data' => '2027-03-10', 'valor_total_centavos' => 100000], [
            'tipo' => $aporte['tipo'],
            'data' => $aporte['data'],
            'valor_total_centavos' => (int)$aporte['valor_total_centavos'],
        ]);
    }

    public function testSemValorCadastraSemAplicacao(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['valor' => '', 'conta_origem_id' => '', 'data' => '']));

        $this->assertSame([], $investimento->getErrors());
        $this->assertSame(0, $this->saldoDaConta($investimento->conta_id));
        $this->assertSame(0, $this->contar('lancamentos'));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidos(): array
    {
        return [
            'sem nome' => [['nome' => '  '], 'nome'],
            'tipo desconhecido' => [['tipo' => 'poupanca'], 'tipo'],
            'sem resgate' => [['resgate' => ''], 'resgate'],
            'vencimento inválido' => [['vence_em' => '2027-02-30'], 'vence_em'],
            'valor inválido' => [['valor' => 'dez'], 'valor'],
            'valor zero' => [['valor' => '0,00'], 'valor'],
            'sem conta de origem' => [['conta_origem_id' => ''], 'conta_origem_id'],
            'data futura' => [['data' => '2027-03-16'], 'data'],
            'data antes de 2027' => [['data' => '2026-12-31'], 'data'],
        ];
    }

    /**
     * @param array<string, string> $troca
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidos')]
    public function testComErroNaoGravaNada(array $troca, string $campo): void
    {
        $investimento = $this->cadastrar->criar($this->dados($troca));

        $this->assertArrayHasKey($campo, $investimento->getErrors());
        $this->assertSame(0, $this->contar('investimentos'));
        $this->assertSame(0, $this->contar('lancamentos'));
        if ($campo !== 'nome') {
            // O digitado volta ao formulário.
            $this->assertSame('Aplicação de exemplo', $investimento->get('nome'));
            $this->assertSame($troca['valor'] ?? '1.000,00', $investimento->get('valor'));
        }
    }

    public function testAplicacaoRecusadaDesfazTudoEVoltaComODigitado(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['chave_envio' => 'sem-chave']));

        $this->assertSame(['Envio sem identificação. Abra o formulário de novo.'], array_values($investimento->getError('valor')));
        $this->assertTrue($investimento->isNew());
        $this->assertTrue($investimento->conta->isNew());
        $this->assertSame('Aplicação de exemplo', $investimento->get('nome'));
        $this->assertSame(0, $this->contar('investimentos'));
        $this->assertSame(0, (int)$this->conexao->execute("SELECT COUNT(*) FROM contas WHERE tipo = 'investimento'")->fetchColumn(0));
    }

    public function testObjetivoPrecisaSerDoGrupoObjetivo(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['objetivo_id' => (string)$this->ids['categoria_refeicao']]));

        $this->assertArrayHasKey('objetivo_id', $investimento->getErrors());
        $this->assertSame(0, $this->contar('investimentos'));
    }

    public function testContaDeOrigemPrecisaGuardarDinheiro(): void
    {
        foreach (['conta_mae', 'conta_vr'] as $conta) {
            $investimento = $this->cadastrar->criar($this->dados(['conta_origem_id' => (string)$this->ids[$conta]]));

            $this->assertArrayHasKey('conta_origem_id', $investimento->getErrors(), $conta);
        }
        $this->assertSame(0, $this->contar('investimentos'));
    }

    public function testNomeRepetidoNaoGrava(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['nome' => 'Conta inter']));

        $this->assertArrayHasKey('nome', $investimento->getErrors());
        $this->assertSame(0, $this->contar('lancamentos'));
    }

    public function testEditaOsDadosSemMudarOSaldo(): void
    {
        $investimento = $this->cadastrar->criar($this->dados());

        $editado = $this->cadastrar->editar($investimento->id, [
            'nome' => 'Aplicação renomeada',
            'banco' => '',
            'tipo' => 'fundo_imobiliario',
            'objetivo_id' => '',
            'resgate' => 'outro',
            'vence_em' => '2028-06-01',
            'valor' => '9.999,00',
            'conta_id' => (string)$this->ids['conta_bradesco'],
        ]);

        $this->assertSame([], $editado->getErrors());
        $linha = $this->linha($investimento->id);
        $this->assertSame('Aplicação renomeada', $linha['nome']);
        $this->assertNull($linha['banco']);
        $this->assertSame('fundo_imobiliario', $linha['tipo']);
        $this->assertNull($linha['objetivo_id']);
        $this->assertSame('outro', $linha['resgate']);
        $this->assertSame('2028-06-01', $linha['vence_em']);
        $this->assertSame($investimento->conta_id, (int)$linha['conta_id']);
        $this->assertSame(100000, $this->saldoDaConta($investimento->conta_id));
        $this->assertSame(1, $this->contar('lancamentos'));
    }

    public function testDisponivelParaOLivreMarcaEDesmarcaSoQuandoVem(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['entra_no_livre' => '1']));
        $this->assertSame(1, (int)$this->linha($investimento->id)['entra_no_livre']);

        $semCampo = $this->dados();
        unset($semCampo['valor']);
        $this->cadastrar->editar($investimento->id, $semCampo);
        $this->assertSame(1, (int)$this->linha($investimento->id)['entra_no_livre']);

        $this->cadastrar->editar($investimento->id, ['entra_no_livre' => '0'] + $semCampo);
        $this->assertSame(0, (int)$this->linha($investimento->id)['entra_no_livre']);
    }

    public function testEditarComErroNaoGrava(): void
    {
        $investimento = $this->cadastrar->criar($this->dados());

        $editado = $this->cadastrar->editar($investimento->id, ['nome' => '', 'tipo' => 'cdb', 'resgate' => 'no_dia']);

        $this->assertArrayHasKey('nome', $editado->getErrors());
        $this->assertSame('Aplicação de exemplo', $this->linha($investimento->id)['nome']);
    }

    public function testComSaldoNaoArquiva(): void
    {
        $investimento = $this->cadastrar->criar($this->dados());

        $this->expectException(InvestimentoRecusadoException::class);
        $this->cadastrar->arquivar($investimento->id);
    }

    public function testSemSaldoArquivaEReativa(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['valor' => '']));

        $this->cadastrar->arquivar($investimento->id);
        $this->assertNotNull($this->linha($investimento->id)['arquivada_em']);

        $this->cadastrar->reativar($investimento->id);
        $this->assertNull($this->linha($investimento->id)['arquivada_em']);
    }

    public function testExcluiOInvestimentoEOsRegistrosEDevolveODinheiro(): void
    {
        $investimento = $this->cadastrar->criar($this->dados());

        $this->nova()->excluir($investimento->id);

        $linha = $this->linha($investimento->id);
        $this->assertNotNull($linha['excluida_em']);
        $this->assertNotNull($linha['arquivada_em']);
        $this->assertSame(0, $this->saldo('inter'));
        $this->assertSame(0, $this->saldoDaConta($investimento->conta_id));
        $this->assertSame(0, $this->contar('lancamentos') - (int)$this->conexao->execute(
            'SELECT COUNT(*) FROM lancamentos WHERE deleted_at IS NOT NULL',
        )->fetchColumn(0));
        // O nome fica livre para um investimento novo.
        $outro = $this->nova()->criar($this->dados(['chave_envio' => self::chave(8)]));
        $this->assertSame([], $outro->getErrors());
        $this->expectException(RecordNotFoundException::class);
        $this->cadastrar->buscar($investimento->id);
    }

    public function testDesfazerAExclusaoVoltaComoEstava(): void
    {
        $investimento = $this->cadastrar->criar($this->dados());
        $this->cadastrar->editar($investimento->id, ['nome' => 'Aplicação de exemplo', 'tipo' => 'cdb', 'resgate' => 'no_dia', 'objetivo_id' => '']);
        $antes = $this->linha($investimento->id);

        $this->nova()->excluir($investimento->id);
        $this->nova()->restaurar($investimento->id);

        $depois = $this->linha($investimento->id);
        $this->assertNull($depois['excluida_em']);
        $this->assertNull($depois['arquivada_em']);
        $this->assertSame($antes['nome'], $depois['nome']);
        $this->assertSame(-100000, $this->saldo('inter'));
        $this->assertSame(100000, $this->saldoDaConta($investimento->conta_id));
        $this->assertSame($investimento->id, $this->cadastrar->buscar($investimento->id)->id);
    }

    public function testArquivarEReativarMantemOBanco(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['valor' => '', 'banco' => 'inter']));

        $this->cadastrar->arquivar($investimento->id);
        $this->assertSame('inter', $this->cadastrar->buscar($investimento->id)->conta?->banco);
        $this->cadastrar->reativar($investimento->id);
        $this->assertSame('inter', $this->cadastrar->buscar($investimento->id)->conta?->banco);
    }

    public function testArquivadoExcluidoVoltaArquivado(): void
    {
        $investimento = $this->cadastrar->criar($this->dados(['valor' => '']));
        $this->cadastrar->arquivar($investimento->id);
        $arquivada = $this->linha($investimento->id)['arquivada_em'];

        $this->nova()->excluir($investimento->id);
        $this->nova()->restaurar($investimento->id);

        $this->assertSame($arquivada, $this->linha($investimento->id)['arquivada_em']);
    }

    public function testExclusaoSoLevaOsRegistrosQueEstavamAtivos(): void
    {
        $investimento = $this->cadastrar->criar($this->dados());
        $gravar = new GravarLancamento(new Date(self::HOJE));
        $segunda = $gravar->criar([
            'chave_envio' => self::chave(9),
            'tipo' => 'aporte',
            'data' => '2027-03-12',
            'valor_total_centavos' => 5000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -5000],
                ['conta_id' => $investimento->conta_id, 'valor_centavos' => 5000],
            ],
        ]);
        $gravar->excluir($segunda->id, $segunda->versao);

        $this->nova()->excluir($investimento->id);
        $this->nova()->restaurar($investimento->id);

        $this->assertSame(100000, $this->saldoDaConta($investimento->conta_id));
        $this->assertSame(0, $this->saldo('bradesco'));
    }

    public function testDesfazerComONomeJaUsadoRecusa(): void
    {
        $investimento = $this->cadastrar->criar($this->dados());
        $this->nova()->excluir($investimento->id);
        $this->nova()->criar($this->dados(['valor' => '']));

        try {
            $this->nova()->restaurar($investimento->id);
            $this->fail('Deveria recusar.');
        } catch (InvestimentoRecusadoException $recusado) {
            $this->assertStringContainsString('Aplicação de exemplo', $recusado->getMessage());
        }
        $this->assertNotNull($this->linha($investimento->id)['excluida_em']);
        $this->assertSame(0, $this->saldo('inter'));
    }

    public function testDesfazerOQueNaoFoiExcluidoRecusa(): void
    {
        $investimento = $this->cadastrar->criar($this->dados());

        $this->expectException(InvestimentoRecusadoException::class);
        $this->cadastrar->restaurar($investimento->id);
    }

    public function testInvestimentoDeOutroPerfilNaoAparece(): void
    {
        $contaVr = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'investimento', 'nome' => 'Aplicação da empresa']);
        $id = $this->inserir('investimentos', [
            'perfil_id' => $this->ids['perfil_vr'],
            'conta_id' => $contaVr,
            'tipo' => 'cdb',
            'resgate' => 'no_dia',
        ]);

        $this->expectException(RecordNotFoundException::class);
        $this->cadastrar->excluir($id);
    }
}
