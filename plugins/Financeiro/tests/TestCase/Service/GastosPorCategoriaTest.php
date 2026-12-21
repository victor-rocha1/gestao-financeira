<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\GastosPorCategoria;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * O gasto de cada categoria principal mês a mês (HU-28): pela competência, só gasto, sem
 * excluídos e sem parcela futura. Valores fictícios.
 */
class GastosPorCategoriaTest extends TestCase
{
    use DadosDoPerfilTrait;
    use LancamentosDeExemploTrait;

    private int $mercado;

    private int $padaria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->mercado = $this->categoria('Mercado');
        $this->padaria = $this->categoria('Padaria', $this->mercado);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array<int, array<string, int>>
     */
    private function ler(string $inicio = '2027-01-01', string $fim = '2027-12-31'): array
    {
        return (new GastosPorCategoria(new Date('2027-05-14')))->porMes(new Date($inicio), new Date($fim));
    }

    public function testSubcategoriaSomaNaPrincipal(): void
    {
        $this->gasto($this->mercado, 10000, '2027-05-03');
        $this->gasto($this->padaria, 2550, '2027-05-04');
        $this->gasto($this->mercado, 700, '2027-04-30');

        $this->assertSame([$this->mercado => ['2027-04' => 700, '2027-05' => 12550]], $this->ler());
    }

    public function testParcelaContaNoMesDelaESemAsFuturas(): void
    {
        // Três parcelas de 100: março, abril e maio. Hoje é maio: junho não existe ainda.
        $this->compra($this->mercado, 30000, '2027-03-20', 3);
        $this->compra($this->mercado, 40000, '2027-05-02', 4);

        $this->assertSame(
            [$this->mercado => ['2027-03' => 10000, '2027-04' => 10000, '2027-05' => 20000]],
            $this->ler(),
        );
        $this->assertSame([$this->mercado => ['2027-04' => 10000]], $this->ler('2027-04-01', '2027-04-30'));
    }

    public function testSemExcluidoSemEntradaESemOutroPerfil(): void
    {
        $this->excluir($this->gasto($this->mercado, 5000, '2027-05-03'));
        $this->receita(450000, '2027-05-05');
        $vr = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_vr'], 'grupo' => 'gasto', 'nome' => 'Da empresa']);
        PerfilAberto::definir($this->ids['perfil_vr']);
        $this->conexao->insert('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'banco', 'nome' => 'Outra']);
        $this->ids['conta_vr2'] = (int)$this->conexao->getDriver()->lastInsertId();
        $this->gasto($vr, 9900, '2027-05-03', 'vr2');
        PerfilAberto::definir($this->ids['perfil_pessoal']);

        $this->assertSame([], $this->ler());
    }

    public function testBateComOResumoDeMovimentacoes(): void
    {
        $this->gasto($this->mercado, 10000, '2027-05-03');
        $this->gasto($this->ids['categoria_refeicao'], 4321, '2027-05-09');
        $this->compra($this->padaria, 30000, '2027-03-20', 3);
        $this->compra($this->mercado, 12000, '2027-05-02', 2);
        $this->excluir($this->gasto($this->mercado, 5000, '2027-05-03'));

        foreach (['2027-03', '2027-04', '2027-05'] as $mes) {
            $inicio = new Date("$mes-01");
            $soma = array_sum(array_map(fn(array $meses): int => $meses[$mes] ?? 0, $this->ler($inicio->format('Y-m-d'), $inicio->lastOfMonth()->format('Y-m-d'))));
            $resumo = (new ListaDeMovimentacoes(new Date('2027-05-14')))->listar(['periodo' => $mes, 'categoria' => null, 'conta' => null, 'busca' => '']);
            $this->assertSame($resumo['resumo']['despesas'], $soma, $mes);
        }
    }
}
