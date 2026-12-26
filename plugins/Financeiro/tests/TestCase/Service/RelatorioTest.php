<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\MovimentarConta;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\Relatorio;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * O relatório do mês (HU-29): receitas e despesas mês a mês com a frase do resultado, como os
 * gastos foram pagos, para onde foi o dinheiro e o ajuste à parte. Hoje é 14 de maio de 2027.
 * Valores fictícios.
 */
class RelatorioTest extends TestCase
{
    use DadosDoPerfilTrait;
    use LancamentosDeExemploTrait;
    use ChecklistDeExemploTrait;

    private int $mercado;

    private int $lazer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->mercado = $this->categoria('Mercado');
        $this->lazer = $this->categoria('Lazer', null, 'rosa');
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function mes(string $mes = '2027-05-01'): array
    {
        return (new Relatorio(new Date('2027-05-14')))->doMes(new Date($mes));
    }

    private static function reais(int $centavos): string
    {
        return Formatador::formatarMoeda($centavos);
    }

    /**
     * Receita de 1.000 por mês; despesas de 600, 700, 900 em janeiro, fevereiro e março.
     */
    private function tresMeses(): void
    {
        foreach (['01' => 60000, '02' => 70000, '03' => 90000] as $mes => $gasto) {
            $this->receita(100000, "2027-$mes-05");
            $this->gasto($this->mercado, $gasto, "2027-$mes-10");
        }
    }

    public function testReceitasEDespesasDeJaneiroAteOMes(): void
    {
        $this->tresMeses();

        $relatorio = $this->mes('2027-03-01');

        $this->assertSame(['2027-01', '2027-02', '2027-03'], array_map(fn(array $mes): string => $mes['mes']->format('Y-m'), $relatorio['meses']));
        $this->assertSame([100000, 100000, 100000], array_column($relatorio['meses'], 'receitas'));
        $this->assertSame([60000, 70000, 90000], array_column($relatorio['meses'], 'despesas'));
        $this->assertSame(100000, $relatorio['receitas']);
        $this->assertSame(90000, $relatorio['despesas']);
        $this->assertFalse($relatorio['vazio']);
    }

    public function testFraseQuandoSobrouEmTodos(): void
    {
        $this->tresMeses();

        $this->assertSame('Sim, nos três meses. O menor resultado foi em março, com ' . self::reais(10000) . '.', $this->mes('2027-03-01')['frase']);
    }

    public function testFraseComMesesNoVermelho(): void
    {
        $this->tresMeses();
        $this->gasto($this->lazer, 50000, '2027-02-20');
        $this->gasto($this->lazer, 20000, '2027-03-20');

        $this->assertSame('Não em fevereiro e março.', $this->mes('2027-03-01')['frase']);
    }

    public function testFraseComUmMesSo(): void
    {
        $this->receita(100000, '2027-01-05');
        $this->gasto($this->mercado, 60000, '2027-01-10');
        $this->assertSame('Sim, sobraram ' . self::reais(40000) . '.', $this->mes('2027-01-01')['frase']);

        $this->gasto($this->mercado, 50000, '2027-01-11');
        $this->assertSame('Não, faltaram ' . self::reais(10000) . '.', $this->mes('2027-01-01')['frase']);
    }

    public function testMesSemMovimentacaoNaoContaNaFrase(): void
    {
        $this->receita(100000, '2027-01-05');
        $this->gasto($this->mercado, 60000, '2027-01-10');
        $this->receita(100000, '2027-03-05');
        $this->gasto($this->mercado, 70000, '2027-03-10');

        $this->assertSame('Sim, nos dois meses. O menor resultado foi em março, com ' . self::reais(30000) . '.', $this->mes('2027-03-01')['frase']);
    }

    public function testComoPagueiDiretoEPorCartao(): void
    {
        $this->gasto($this->mercado, 15000, '2027-05-03');
        $this->compra($this->mercado, 9000, '2027-05-02');
        // Parcela de abril que cai em maio: conta no cartão de maio.
        $this->compra($this->lazer, 20000, '2027-04-20', 2);
        $this->conexao->update('contas', ['nome' => 'Cartão Inter', 'banco' => 'inter'], ['id' => $this->ids['conta_cartao']]);

        $pagamento = $this->mes()['pagamento'];

        $this->assertSame(15000, $pagamento['conta']);
        $this->assertSame([['nome' => 'Inter', 'cor' => 'inter', 'valor' => 19000]], $pagamento['cartoes']);
        $this->assertSame($this->mes()['despesas'], $pagamento['conta'] + array_sum(array_column($pagamento['cartoes'], 'valor')));
    }

    public function testDoisCartoesDoMesmoBancoAparecemPeloNome(): void
    {
        $this->compra($this->mercado, 9000, '2027-05-02');
        $primeiro = $this->ids['conta_cartao'];
        $this->conexao->update('contas', ['nome' => 'Inter principal', 'banco' => 'inter'], ['id' => $primeiro]);
        // O próximo compra() cria outro cartão.
        $this->cartao = null;
        $this->compra($this->lazer, 4000, '2027-05-03');
        $this->conexao->update('contas', ['nome' => 'Inter adicional', 'banco' => 'inter'], ['id' => $this->ids['conta_cartao']]);

        $this->assertSame([
            ['nome' => 'Inter principal', 'cor' => 'inter', 'valor' => 9000],
            ['nome' => 'Inter adicional', 'cor' => 'inter', 'valor' => 4000],
        ], $this->mes()['pagamento']['cartoes']);
    }

    public function testParaOndeFoiComOMesAnterior(): void
    {
        $this->gasto($this->mercado, 50910, '2027-05-03');
        $this->gasto($this->mercado, 80600, '2027-04-03');
        $this->gasto($this->lazer, 4300, '2027-04-10');
        $outra = $this->categoria('Sem gasto');

        $relatorio = $this->mes();

        $this->assertSame(['Mercado', 'Lazer'], array_map(fn(array $item): string => $item['categoria']->nome, $relatorio['categorias']));
        $this->assertSame([50910, 0], array_column($relatorio['categorias'], 'valor'));
        $this->assertSame([80600, 4300], array_column($relatorio['categorias'], 'anterior'));
        $this->assertSame(80600, $relatorio['maior']);
        $this->assertNotContains($outra, array_map(fn(array $item): int => $item['categoria']->id, $relatorio['categorias']));
    }

    public function testAjusteSeparadoForaDasReceitasEDespesas(): void
    {
        $this->receita(100000, '2027-05-05');
        (new MovimentarConta($this->gravar()))->ajustar([
            'conta_id' => $this->ids['conta_inter'],
            'saldo_centavos' => 105000,
            'motivo' => 'Diferença do banco',
            'descricao' => null,
            'data' => new Date('2027-05-12'),
            'chave_envio' => self::chave(999),
        ]);

        $relatorio = $this->mes();

        $this->assertSame(5000, $relatorio['ajuste']);
        $this->assertSame(100000, $relatorio['receitas']);
        $this->assertSame(0, $relatorio['despesas']);
    }

    public function testTotaisBatemComMovimentacoes(): void
    {
        $this->tresMeses();
        $this->compra($this->lazer, 30000, '2027-02-20', 3);
        $this->excluir($this->gasto($this->mercado, 1234, '2027-03-11'));

        foreach (['2027-01', '2027-02', '2027-03', '2027-04', '2027-05'] as $mes) {
            $relatorio = $this->mes("$mes-01");
            $resumo = (new ListaDeMovimentacoes(new Date('2027-05-14')))->listar(['periodo' => $mes, 'categoria' => null, 'conta' => null, 'busca' => ''])['resumo'];
            $this->assertSame([$resumo['receitas'], $resumo['despesas']], [$relatorio['receitas'], $relatorio['despesas']], $mes);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function ano(int $ano = 2027): array
    {
        return (new Relatorio(new Date('2027-05-14')))->doAno($ano);
    }

    public function testAnoComOsTotaisESomaDosMeses(): void
    {
        $this->tresMeses();
        $this->compra($this->lazer, 30000, '2027-04-20', 3);

        $ano = $this->ano();

        $this->assertSame(300000, $ano['receitas']);
        // A parcela de junho ainda não conta.
        $this->assertSame(240000, $ano['despesas']);
        $this->assertSame(60000, $ano['sobra']);
        $this->assertSame(['jan', 'fev', 'mar', 'abr', 'mai'], array_map(fn(array $mes): string => mb_substr(Formatador::nomeDoMes($mes['mes']), 0, 3), $ano['meses']));
        $this->assertSame($ano['receitas'], array_sum(array_column($ano['meses'], 'receitas')));
        $this->assertSame($ano['despesas'], array_sum(array_column($ano['meses'], 'despesas')));
        foreach ($ano['meses'] as $mes) {
            $doMes = $this->mes($mes['mes']->format('Y-m-d'));
            $this->assertSame([$doMes['receitas'], $doMes['despesas']], [$mes['receitas'], $mes['despesas']]);
        }
    }

    public function testAnoAvisaOMesEmAndamento(): void
    {
        $this->assertSame('2027-05', $this->ano()['emAndamento']?->format('Y-m'));
        $this->assertNull($this->ano(2026)['emAndamento']);
    }

    public function testAnoPorCategoriaComPorcentagem(): void
    {
        $this->tresMeses();
        $this->gasto($this->lazer, 30000, '2027-04-20');

        $ano = $this->ano();

        $this->assertSame(['Mercado', 'Lazer'], array_map(fn(array $item): string => $item['categoria']->nome, $ano['categorias']));
        $this->assertSame([220000, 30000], array_column($ano['categorias'], 'valor'));
        $this->assertSame([88, 12], array_column($ano['categorias'], 'porcentagem'));
        $this->assertSame(220000, $ano['maior']);
        $this->assertFalse($ano['vazio']);
        $this->assertTrue($this->ano(2026)['vazio']);
    }

    /**
     * O estorno (HU-36) de um gasto de antes de 2027 deixa a categoria negativa: a porcentagem
     * das outras é sobre o que elas somam, e o total zerado não quebra a tela.
     */
    public function testAnoComCategoriaNegativaPeloEstorno(): void
    {
        $this->gasto($this->mercado, 30000, '2027-05-03');
        $this->gasto($this->lazer, 10000, '2027-05-04');
        $this->estorno($this->lazer, 40000, '2027-05-05');

        $ano = $this->ano();

        $this->assertSame(0, $ano['despesas']);
        $this->assertFalse($ano['vazio']);
        $this->assertFalse($this->mes()['vazio']);
        $this->assertSame([30000], array_column($ano['categorias'], 'valor'));
        $this->assertSame([100], array_column($ano['categorias'], 'porcentagem'));
    }

    public function testMesVazio(): void
    {
        $this->tresMeses();

        $abril = $this->mes('2027-04-01');

        $this->assertTrue($abril['vazio']);
        $this->assertSame([0], array_column($abril['categorias'], 'valor'));
        $this->assertSame([90000], array_column($abril['categorias'], 'anterior'));
    }

    public function testFaturaPagaEInvestidoAparecemForaDaSobra(): void
    {
        $this->receita(100000, '2027-05-05');
        $this->compra($this->mercado, 30000, '2027-04-10');
        (new \Financeiro\Action\PagarFatura($this->gravar()))->executar($this->cartao, new Date('2027-05-01'), [
            'valor_centavos' => 30000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-10'),
            'juros_centavos' => 0,
            'juros_categoria_id' => null,
            'chave_envio' => self::chave($this->envio++),
        ]);
        $investimento = $this->investimento();
        $this->aporte($investimento, 20000, '2027-05-11');
        $this->aporte($investimento, 5000, '2027-04-11');

        $this->assertSame(['faturas' => 30000, 'investido' => 20000], $this->mes()['fora']);
        $this->assertSame(['faturas' => 30000, 'investido' => 25000], (new Relatorio(new Date('2027-05-14')))->doAno(2027)['fora']);
        $this->assertSame(['faturas' => 0, 'investido' => 0], $this->mes('2027-03-01')['fora']);
    }

    public function testInvestidoSaiDaSobraENaoViraDespesa(): void
    {
        $this->tresMeses();
        $investimento = $this->investimento();
        $this->aporte($investimento, 35000, '2027-02-11');
        $this->resgate($investimento, 5000, '2027-03-11');

        $marco = $this->mes('2027-03-01');
        $this->assertSame([0, 35000, -5000], array_column($marco['meses'], 'investido'));
        $this->assertSame([40000, -5000, 15000], array_column($marco['meses'], 'sobra'));
        $this->assertSame([60000, 70000, 90000], array_column($marco['meses'], 'despesas'));
        $this->assertSame('Não em fevereiro.', $marco['frase']);

        $ano = $this->ano();
        $this->assertSame([300000, 220000, 30000, 50000], [$ano['receitas'], $ano['despesas'], $ano['fora']['investido'], $ano['sobra']]);
        $this->assertSame($ano['sobra'], array_sum(array_column($ano['meses'], 'sobra')));
    }

    /**
     * Pela categoria do investimento, somando as aplicações dela; sem categoria, o nome da aplicação.
     */
    public function testInvestimentosPorCategoriaSeparadosDosGastos(): void
    {
        $this->gasto($this->mercado, 60000, '2027-05-03');
        $viagens = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'objetivo', 'nome' => 'Viagens de teste']);
        foreach (['Um' => 10000, 'Dois' => 5000] as $nome => $valor) {
            $id = $this->investimento($nome);
            $this->conexao->update('investimentos', ['objetivo_id' => $viagens], ['id' => $id]);
            $this->aporte($id, $valor, '2027-05-04');
        }
        $solta = $this->investimento('Sem categoria');
        $this->aporte($solta, 25000, '2027-04-04');
        $this->aporte($solta, 25000, '2027-05-04');
        $this->excluir($this->aporte($solta, 7700, '2027-05-05'));

        $maio = $this->mes();
        $this->assertSame([
            ['nome' => 'Sem categoria', 'valor' => 25000, 'anterior' => 25000],
            ['nome' => 'Viagens de teste', 'valor' => 15000, 'anterior' => 0],
        ], $maio['investimentos']);
        $this->assertSame(['Mercado'], array_map(fn(array $item): string => $item['categoria']->nome, $maio['categorias']));

        $ano = $this->ano();
        // A porcentagem é sobre tudo o que teve destino: 600 gastos e 650 investidos.
        $this->assertSame([
            ['nome' => 'Sem categoria', 'valor' => 50000, 'porcentagem' => 40],
            ['nome' => 'Viagens de teste', 'valor' => 15000, 'porcentagem' => 12],
        ], $ano['investimentos']);
        $this->assertSame([48], array_column($ano['categorias'], 'porcentagem'));
    }

    public function testMesSoComInvestimentoNaoEVazio(): void
    {
        $this->aporte($this->investimento(), 20000, '2027-05-11');

        $this->assertFalse($this->mes()['vazio']);
        $this->assertFalse($this->ano()['vazio']);
        $this->assertSame('Não, faltaram ' . self::reais(20000) . '.', $this->mes()['frase']);
    }

    public function testExplicacaoSoCitaOQueHouveNoPeriodo(): void
    {
        $cartao = ' Compra no cartão conta no mês em que foi feita, e a parcela no mês dela';
        $texto = fn(int $faturas, int $investido): string => str_replace("\u{a0}", ' ', Relatorio::explicacao(['faturas' => $faturas, 'investido' => $investido]));

        $this->assertSame("A sobra é receitas menos despesas. Não é o saldo da conta.$cartao.", $texto(0, 0));
        $this->assertSame("A sobra é receitas menos despesas e menos o que você investiu. Não é o saldo da conta.$cartao: por isso a fatura paga (R$ 300,00) não desconta de novo.", $texto(30000, 20000));
        $this->assertSame("A sobra é receitas menos despesas, mais o que você resgatou dos investimentos. Não é o saldo da conta.$cartao.", $texto(0, -5000));
    }

    public function testGastosDaContaPorCategoriaSemOCartao(): void
    {
        $feira = $this->categoria('Feira', $this->mercado);
        $this->gasto($this->mercado, 15000, '2027-05-03');
        $this->gasto($feira, 5000, '2027-05-04');
        $this->gasto($this->lazer, 30000, '2027-05-05');
        $this->gasto($this->lazer, 7000, '2027-04-05');
        $this->compra($this->lazer, 9000, '2027-05-02');

        $pagamento = $this->mes()['pagamento'];

        // A subcategoria soma na principal; a maior primeiro.
        $this->assertSame([['Lazer', 'rosa', 30000], ['Mercado', 20000]], array_map(
            fn(array $item): array => $item['nome'] === 'Lazer' ? [$item['nome'], $item['cor'], $item['valor']] : [$item['nome'], $item['valor']],
            $pagamento['categorias'],
        ));
        $this->assertSame($pagamento['conta'], array_sum(array_column($pagamento['categorias'], 'valor')));
    }
}
