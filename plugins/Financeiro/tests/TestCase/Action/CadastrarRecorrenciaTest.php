<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarRecorrencia;
use Financeiro\Test\TestCase\Service\ChecklistDeExemploTrait;
use Financeiro\Test\TestCase\Service\LancamentosDeExemploTrait;

/**
 * O cadastro das contas fixas e assinaturas do checklist do mês (HU-31).
 */
class CadastrarRecorrenciaTest extends TestCase
{
    use DadosDoPerfilTrait;
    use LancamentosDeExemploTrait;
    use ChecklistDeExemploTrait;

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

    private function cadastrar(string $hoje = '2027-05-14'): CadastrarRecorrencia
    {
        return new CadastrarRecorrencia(new Date($hoje));
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function conta(array $dados = []): array
    {
        return $dados + [
            'tipo' => 'conta_fixa',
            'nome' => 'Internet',
            'valor' => '119,90',
            'dia_vencimento' => '5',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
            'conta_id' => (string)$this->ids['conta_inter'],
        ];
    }

    public function testCriaContaFixaComInicioNoMesDeHoje(): void
    {
        $item = $this->cadastrar()->criar($this->conta());

        $this->assertSame([], $item->getErrors());
        $this->assertSame(11990, $item->get('valor_centavos'));
        $this->assertSame('2027-05-01', $item->get('inicia_em')->format('Y-m-d'));
        $this->assertSame(1, $item->get('intervalo_meses'));
        $this->assertSame(1, $this->contar('recorrencias'));
    }

    public function testAntesDoSistemaComecaEmJaneiro(): void
    {
        $item = $this->cadastrar('2026-12-21')->criar($this->conta());

        $this->assertSame('2027-01-01', $item->get('inicia_em')->format('Y-m-d'));
    }

    public function testCamposObrigatoriosDaConta(): void
    {
        $item = $this->cadastrar()->criar($this->conta(['nome' => ' ', 'valor' => '0', 'dia_vencimento' => '32', 'categoria_id' => '']));

        $this->assertSame(['nome', 'valor_centavos', 'dia_vencimento', 'categoria_id', 'valor'], array_keys($item->getErrors()));
        $this->assertSame(['Informe um valor maior que zero.'], array_values($item->getError('valor')));
        $this->assertSame('0', $item->getInvalidField('valor'));
        $this->assertSame(0, $this->contar('recorrencias'));
    }

    public function testCategoriaDeEntradaRecusada(): void
    {
        $item = $this->cadastrar()->criar($this->conta(['categoria_id' => (string)$this->ids['categoria_salario']]));

        $this->assertSame(['Escolha a categoria do gasto.'], array_values($item->getError('categoria_id')));
    }

    public function testSubcategoriaDeGastoAceita(): void
    {
        $sub = $this->categoria('Internet', $this->ids['categoria_refeicao']);

        $item = $this->cadastrar()->criar($this->conta(['categoria_id' => (string)$sub]));

        $this->assertSame([], $item->getErrors());
    }

    public function testContaDeOutroPerfilRecusada(): void
    {
        $item = $this->cadastrar()->criar($this->conta(['conta_id' => (string)$this->ids['conta_vr']]));

        $this->assertNotSame([], $item->getError('conta_id'));
    }

    public function testFaturaGravaValorZeroEODiaDoCartao(): void
    {
        $item = $this->cadastrar()->criar([
            'tipo' => 'fatura',
            'nome' => 'Cartão de crédito',
            'conta_id' => (string)$this->contaDoCartao(),
            'valor' => '',
            'dia_vencimento' => '',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
        ]);

        $this->assertSame([], $item->getErrors());
        $this->assertSame(0, $item->get('valor_centavos'));
        $this->assertSame(16, (int)$item->get('dia_vencimento'));
        $this->assertNull($item->get('categoria_id'));
    }

    public function testFaturaPedeUmCartao(): void
    {
        $item = $this->cadastrar()->criar(['tipo' => 'fatura', 'nome' => 'Cartão', 'conta_id' => (string)$this->ids['conta_inter']]);

        $this->assertNotSame([], $item->getError('conta_id'));
    }

    public function testAplicacaoComInvestimentoAtivo(): void
    {
        $investimento = $this->investimento();

        $item = $this->cadastrar()->criar(['tipo' => 'aplicacao', 'nome' => 'Investimentos', 'valor' => '500,00', 'dia_vencimento' => '20', 'investimento_id' => (string)$investimento]);
        $this->assertSame([], $item->getErrors());
        $this->assertSame($investimento, $item->get('investimento_id'));
        $this->assertNull($item->get('conta_id'));

        $this->conexao->update('contas', ['arquivada_em' => '2027-05-01 10:00:00'], ['id' => $this->ids['conta_investimento']]);
        $outro = $this->cadastrar()->criar(['tipo' => 'aplicacao', 'nome' => 'Outra', 'valor' => '500,00', 'dia_vencimento' => '20', 'investimento_id' => (string)$investimento]);
        $this->assertSame(['Escolha um investimento ativo.'], array_values($outro->getError('investimento_id')));
    }

    public function testTipoInvalidoRecusado(): void
    {
        $item = $this->cadastrar()->criar($this->conta(['tipo' => 'outro']));

        $this->assertNotSame([], $item->getError('tipo'));
    }

    public function testEditarNaoMudaOTipo(): void
    {
        $id = $this->cadastrar()->criar($this->conta())->id;

        $item = $this->cadastrar()->editar($id, $this->conta(['tipo' => 'assinatura', 'nome' => 'Internet nova', 'valor' => '129,90']));

        $this->assertSame([], $item->getErrors());
        $salvo = $this->cadastrar()->buscar($id);
        $this->assertSame(['conta_fixa', 'Internet nova', 12990], [$salvo->get('tipo'), $salvo->get('nome'), $salvo->get('valor_centavos')]);
    }

    public function testArquivarTerminaNoMesDeHoje(): void
    {
        $id = $this->cadastrar()->criar($this->conta())->id;

        $this->cadastrar()->arquivar($id);

        $this->assertSame('2027-05-01', $this->cadastrar()->buscar($id)->get('termina_em')->format('Y-m-d'));
    }

    public function testArquivarComContaECategoriaJaArquivadas(): void
    {
        $id = $this->cadastrar()->criar($this->conta())->id;
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-01 10:00:00'], ['id' => $this->ids['conta_inter']]);
        $this->conexao->update('categorias', ['arquivada_em' => '2027-05-01 10:00:00'], ['id' => $this->ids['categoria_refeicao']]);

        $this->cadastrar()->arquivar($id);

        $this->assertSame('2027-05-01', $this->cadastrar()->buscar($id)->get('termina_em')->format('Y-m-d'));
    }

    public function testArquivarDeNovoNaoTrazDeVolta(): void
    {
        $id = $this->cadastrar('2027-02-10')->criar($this->conta())->id;
        $this->cadastrar('2027-02-10')->arquivar($id);

        $this->cadastrar()->arquivar($id);

        $this->assertSame('2027-02-01', $this->cadastrar()->buscar($id)->get('termina_em')->format('Y-m-d'));
    }

    public function testDiaComZeroAEsquerda(): void
    {
        $item = $this->cadastrar()->criar($this->conta(['dia_vencimento' => '05']));

        $this->assertSame([], $item->getErrors());
        $this->assertSame(5, $item->get('dia_vencimento'));
    }

    public function testCartaoEInvestimentoDeOutroPerfilRecusados(): void
    {
        $contaDaEmpresa = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'cartao', 'nome' => 'Cartão da empresa', 'banco' => 'inter']);
        $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $contaDaEmpresa, 'limite_centavos' => 100000, 'dia_fechamento' => 8, 'dia_vencimento' => 16]);
        $investimentoDaEmpresa = $this->inserir('investimentos', [
            'perfil_id' => $this->ids['perfil_vr'],
            'conta_id' => $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'investimento', 'nome' => 'Reserva da empresa']),
            'tipo' => 'cdb',
            'resgate' => 'no_dia',
        ]);

        $fatura = $this->cadastrar()->criar(['tipo' => 'fatura', 'nome' => 'Cartão', 'conta_id' => (string)$contaDaEmpresa]);
        $aplicacao = $this->cadastrar()->criar(['tipo' => 'aplicacao', 'nome' => 'Reserva', 'valor' => '500,00', 'dia_vencimento' => '20', 'investimento_id' => (string)$investimentoDaEmpresa]);

        $this->assertNotSame([], $fatura->getError('conta_id'));
        $this->assertNotSame([], $aplicacao->getError('investimento_id'));
        $this->assertSame(0, $this->contar('recorrencias'));
    }

    public function testValorVariaRepeticaoAnualEOPrimeiroEUltimoMes(): void
    {
        $item = $this->cadastrar()->criar($this->conta([
            'nome' => 'IPTU',
            'valor_varia' => '1',
            'repeticao' => 'anual',
            'primeiro_mes' => '2027-08',
            'ultimo_mes' => '2030-08',
        ]));

        $this->assertSame([], $item->getErrors());
        $salvo = $this->cadastrar()->buscar($item->id);
        $this->assertTrue($salvo->get('valor_varia'));
        $this->assertSame(12, $salvo->get('intervalo_meses'));
        $this->assertSame('2027-08-01', $salvo->get('inicia_em')->format('Y-m-d'));
        $this->assertSame('2030-08-01', $salvo->get('termina_em')->format('Y-m-d'));
    }

    public function testUltimoMesAntesDoPrimeiroRecusado(): void
    {
        $item = $this->cadastrar()->criar($this->conta(['primeiro_mes' => '2027-08', 'ultimo_mes' => '2027-06']));

        $this->assertNotSame([], $item->getError('ultimo_mes'));
        $this->assertSame(0, $this->contar('recorrencias'));
    }

    public function testMesInvalidoRecusado(): void
    {
        $item = $this->cadastrar()->criar($this->conta(['primeiro_mes' => 'maio']));

        $this->assertNotSame([], $item->getError('primeiro_mes'));
        $this->assertSame(0, $this->contar('recorrencias'));
    }

    public function testEditarSemOsCamposNovosMantemORepetirEOInicio(): void
    {
        $id = $this->cadastrar()->criar($this->conta(['repeticao' => 'anual', 'primeiro_mes' => '2027-08']))->id;

        $this->cadastrar()->editar($id, $this->conta(['valor' => '129,90']));

        $salvo = $this->cadastrar()->buscar($id);
        $this->assertSame(12, $salvo->get('intervalo_meses'));
        $this->assertSame('2027-08-01', $salvo->get('inicia_em')->format('Y-m-d'));
        $this->assertFalse($salvo->get('valor_varia'));
    }

    public function testDeOutroPerfilNaoEncontra(): void
    {
        $id = $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'], 'nome' => 'Da empresa', 'tipo' => 'assinatura', 'categoria_id' => null,
            'valor_centavos' => 1000, 'dia_vencimento' => 2, 'intervalo_meses' => 1, 'inicia_em' => '2027-01-01',
        ]);

        $this->expectException(RecordNotFoundException::class);
        $this->cadastrar()->editar($id, $this->conta());
    }
}
