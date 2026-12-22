<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\PagarConta;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\LivreNoCaixa;

/**
 * Pagamentos da empresa (HU-33 F6): a lista do mês (ContasAPagarDoMes), o "Já paguei" e o
 * separado para impostos (PagarConta). Valores fictícios.
 */
class PagarContaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private Date $hoje;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->hoje = new Date('2027-05-14');
        $vr = $this->ids['perfil_vr'];
        $this->ids['contabilidade'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'gasto', 'nome' => 'Contabilidade']);
        $this->ids['projetos'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'entrada', 'nome' => 'Projetos']);
        $this->ids['fixa'] = $this->recorrencia('Contabilidade', 18000, 17);
        PerfilAberto::definir($vr);
        $this->gravar()->criar([
            'chave_envio' => self::chave(90),
            'tipo' => 'receita',
            'data' => '2027-05-02',
            'descricao' => 'Entrada de teste',
            'valor_total_centavos' => 100000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_vr'], 'valor_centavos' => 100000],
                ['categoria_id' => $this->ids['projetos'], 'valor_centavos' => -100000, 'competencia' => '2027-05-01'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function recorrencia(string $nome, int $valor, int $dia, string $inicio = '2027-01-01', int $intervalo = 1): int
    {
        return $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'],
            'nome' => $nome,
            'tipo' => 'conta_fixa',
            'categoria_id' => $this->ids['contabilidade'],
            'conta_id' => $this->ids['conta_vr'],
            'valor_centavos' => $valor,
            'dia_vencimento' => $dia,
            'intervalo_meses' => $intervalo,
            'inicia_em' => $inicio,
        ]);
    }

    private function gravar(): GravarLancamento
    {
        return new GravarLancamento($this->hoje, $this->ids['usuario']);
    }

    private function acao(): PagarConta
    {
        return new PagarConta($this->gravar(), $this->hoje);
    }

    private function pagar(int $chave = 1): void
    {
        $this->acao()->pagar($this->ids['fixa'], ['conta_id' => $this->ids['conta_vr'], 'data' => $this->hoje, 'chave_envio' => self::chave($chave)]);
    }

    public function testContaFixaDoMesEstaAPagar(): void
    {
        $lista = (new ContasAPagarDoMes())->ler($this->hoje);

        $this->assertSame(['Contabilidade'], array_column($lista['pendentes'], 'nome'));
        $this->assertSame('2027-05-17', $lista['pendentes'][0]['vence_em']->format('Y-m-d'));
        $this->assertSame(18000, $lista['total_pendente']);
        $this->assertSame([], $lista['pagas']);
    }

    public function testIntervaloDeDoisMesesPulaOMes(): void
    {
        $this->recorrencia('Taxa bimestral', 5000, 20, '2027-04-01', 2);

        $this->assertSame(['Contabilidade'], array_column((new ContasAPagarDoMes())->ler($this->hoje)['pendentes'], 'nome'));
    }

    public function testJaPagueiGravaOGastoEPassaParaPagos(): void
    {
        $this->pagar();

        $this->assertSame(100000 - 18000, $this->saldo('vr'));
        $lista = (new ContasAPagarDoMes())->ler($this->hoje);
        $this->assertSame([], $lista['pendentes']);
        $this->assertSame(['Contabilidade'], array_column($lista['pagas'], 'nome'));
        $this->assertSame('2027-05-14', $lista['pagas'][0]['pago_em']->format('Y-m-d'));
        $gasto = $this->conexao->execute("SELECT tipo, descricao FROM lancamentos WHERE tipo = 'gasto'")->fetchAll('assoc');
        $this->assertSame([['tipo' => 'gasto', 'descricao' => 'Contabilidade']], $gasto);
    }

    public function testDesfazerOPagamentoVoltaAPendenteEPagaDeNovo(): void
    {
        $this->pagar();
        $gasto = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'gasto'")->fetch('assoc')['id'];
        $this->gravar()->excluir($gasto, 1);

        $lista = (new ContasAPagarDoMes())->ler($this->hoje);
        $this->assertSame(['Contabilidade'], array_column($lista['pendentes'], 'nome'));
        $this->assertSame(100000 - 18000, (new LivreNoCaixa())->ler($this->hoje)['livre']);

        $this->pagar(2);
        $this->assertSame(['Contabilidade'], array_column((new ContasAPagarDoMes())->ler($this->hoje)['pagas'], 'nome'));
        $this->assertSame(1, $this->contar('contas_a_pagar'));
    }

    public function testGastoLancadoPeloLancarJaPagaAContaFixa(): void
    {
        (new \Financeiro\Action\LancarGasto($this->gravar()))->executar([
            'valor_centavos' => 18000,
            'categoria_id' => $this->ids['contabilidade'],
            'conta_id' => $this->ids['conta_vr'],
            'data' => new Date('2027-05-12'),
            'descricao' => null,
            'chave_envio' => self::chave(7),
        ]);

        $lista = (new ContasAPagarDoMes())->ler($this->hoje);
        $this->assertSame([], $lista['pendentes']);
        $this->assertSame('2027-05-12', $lista['pagas'][0]['pago_em']->format('Y-m-d'));
        // Descontado uma vez só: saldo 1.000 − 180, nada pendente.
        $this->assertSame(100000 - 18000, (new LivreNoCaixa())->ler($this->hoje)['livre']);
    }

    public function testOLivreNaoMudaAoPagar(): void
    {
        $antes = (new LivreNoCaixa())->ler($this->hoje)['livre'];
        $this->pagar();

        $this->assertSame(100000 - 18000, $antes);
        $this->assertSame($antes, (new LivreNoCaixa())->ler($this->hoje)['livre']);
    }

    public function testPagarDuasVezesRecusa(): void
    {
        $this->pagar();

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Esta conta já foi paga ou não vence neste mês.');
        $this->pagar(2);
    }

    public function testContaDeOutroPerfilNaoAparece(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);

        $this->assertSame([], (new ContasAPagarDoMes())->ler($this->hoje)['pendentes']);
        $this->expectException(LancamentoRecusadoException::class);
        $this->pagar();
    }

    public function testSeparaParaImpostosETiraDoLivre(): void
    {
        $this->acao()->separarParaImpostos($this->ids['conta_vr'], 30000);
        $this->acao()->separarParaImpostos($this->ids['conta_vr'], 1000);

        $livre = (new LivreNoCaixa())->ler($this->hoje);
        $this->assertSame(31000, $livre['impostos']);
        $this->assertSame(100000 - 18000 - 31000, $livre['livre']);
        $this->assertSame(1, $this->contar('reservas'));
    }

    public function testSepararZeroOuMaisQueOLivreRecusa(): void
    {
        foreach ([0, -100, 90000] as $valor) {
            try {
                $this->acao()->separarParaImpostos($this->ids['conta_vr'], $valor);
                $this->fail("Separou $valor");
            } catch (LancamentoRecusadoException) {
                $this->assertSame(0, $this->contar('reservas'));
            }
        }
    }
}
