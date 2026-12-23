<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarContaAvulsa;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\PagarConta;
use Financeiro\Service\ContasAPagarDoMes;

/**
 * Conta avulsa (HU-34 C5): cadastrar, pagar e cancelar uma conta que não se repete, como o IPVA
 * ou uma consulta. Hoje é 14 de maio de 2027. Valores fictícios.
 */
class CadastrarContaAvulsaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private Date $hoje;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->hoje = new Date('2027-05-14');
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function dados(array $dados = []): array
    {
        return $dados + [
            'nome' => 'IPVA',
            'valor' => '900,00',
            'vence_em' => '2027-05-20',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
            'conta_id' => '',
        ];
    }

    private function cadastrar(): CadastrarContaAvulsa
    {
        return new CadastrarContaAvulsa($this->hoje);
    }

    public function testCadastraEApareceNasPendentesDoMes(): void
    {
        $conta = $this->cadastrar()->criar($this->dados());

        $this->assertSame([], $conta->getErrors());
        $this->assertSame('2027-05-01', $conta->get('competencia')->format('Y-m-d'));
        $pendentes = (new ContasAPagarDoMes())->ler($this->hoje)['pendentes'];
        $this->assertSame([['IPVA', 90000, null]], array_map(fn(array $item): array => [$item['nome'], $item['valor'], $item['recorrencia_id']], $pendentes));
    }

    public function testCamposObrigatorios(): void
    {
        $conta = $this->cadastrar()->criar($this->dados(['nome' => ' ', 'valor' => '0', 'vence_em' => 'amanhã', 'categoria_id' => '']));

        $this->assertNotSame([], $conta->getError('nome'));
        $this->assertNotSame([], $conta->getError('valor'));
        $this->assertNotSame([], $conta->getError('vence_em'));
        $this->assertNotSame([], $conta->getError('categoria_id'));
        $this->assertSame(0, $this->contar('contas_a_pagar'));
    }

    public function testCategoriaDeEntradaRecusada(): void
    {
        $conta = $this->cadastrar()->criar($this->dados(['categoria_id' => (string)$this->ids['categoria_salario']]));

        $this->assertNotSame([], $conta->getError('categoria_id'));
        $this->assertSame(0, $this->contar('contas_a_pagar'));
    }

    public function testDeOutroMesSoApareceNoMesDela(): void
    {
        $this->cadastrar()->criar($this->dados(['vence_em' => '2027-07-10']));

        $this->assertSame([], (new ContasAPagarDoMes())->ler($this->hoje)['pendentes']);
        $this->assertCount(1, (new ContasAPagarDoMes())->ler(new Date('2027-07-01'))['pendentes']);
    }

    public function testPagarGravaOGastoELigaALinha(): void
    {
        $id = (int)$this->cadastrar()->criar($this->dados())->id;

        $lancamento = (new PagarConta(new GravarLancamento($this->hoje), $this->hoje))->pagarAvulsa($id, [
            'conta_id' => $this->ids['conta_inter'],
            'data' => $this->hoje,
            'chave_envio' => self::chave(21),
        ]);

        $this->assertSame(-90000, $this->saldo('inter'));
        $leitura = (new ContasAPagarDoMes())->ler($this->hoje);
        $this->assertSame([], $leitura['pendentes']);
        $this->assertSame(90000, $leitura['total_pago']);
        $this->assertSame($lancamento->id, (int)$this->conexao->execute('SELECT lancamento_id FROM contas_a_pagar')->fetchColumn(0));
    }

    public function testCancelarTiraDaListaEFicaNoHistorico(): void
    {
        $id = (int)$this->cadastrar()->criar($this->dados())->id;

        $this->cadastrar()->cancelar($id);

        $this->assertSame([], (new ContasAPagarDoMes())->ler($this->hoje)['pendentes']);
        $this->assertSame(1, $this->contar('contas_a_pagar'));
        $this->assertNotNull($this->conexao->execute('SELECT cancelada_em FROM contas_a_pagar')->fetchColumn(0));
    }

    public function testContaPagaNaoSeCancela(): void
    {
        $id = (int)$this->cadastrar()->criar($this->dados())->id;
        (new PagarConta(new GravarLancamento($this->hoje), $this->hoje))->pagarAvulsa($id, [
            'conta_id' => $this->ids['conta_inter'],
            'data' => $this->hoje,
            'chave_envio' => self::chave(22),
        ]);

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Conta paga não se cancela.');
        $this->cadastrar()->cancelar($id);
    }

    public function testDeOutroPerfilNaoCancela(): void
    {
        $id = $this->inserir('contas_a_pagar', [
            'perfil_id' => $this->ids['perfil_vr'],
            'nome' => 'Da empresa',
            'categoria_id' => $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_vr'], 'grupo' => 'gasto', 'nome' => 'Da empresa']),
            'valor_centavos' => 1000,
            'competencia' => '2027-05-01',
            'vence_em' => '2027-05-20',
        ]);

        $this->expectException(RecordNotFoundException::class);
        $this->cadastrar()->cancelar($id);
    }
}
