<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Service\ListaDeInvestimentos;
use Financeiro\Service\PainelDoMes;
use Financeiro\Service\SaldosDasContas;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * O resumo do mês no Início (HU-35 D2; Figma: Co-dashboard): os gastos, cada cartão e cada
 * banco sem o dinheiro da mãe, os investimentos, "Onde mais gastei" e o patrimônio. Hoje é 14 de maio
 * de 2027. Valores fictícios.
 */
class PainelDoMesTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-05-14';

    private int $envio = 120;

    private int $cartao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão Exemplo', 'banco' => 'inter']);
        $this->cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 900000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function painel(): PainelDoMes
    {
        return new PainelDoMes(new Date(self::HOJE));
    }

    private function gravar(): GravarLancamento
    {
        return new GravarLancamento(new Date(self::HOJE), $this->ids['usuario']);
    }

    /**
     * @param list<array<string, mixed>> $linhas
     */
    private function lancar(string $tipo, string $data, int $total, array $linhas): void
    {
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => $tipo,
            'data' => $data,
            'descricao' => 'Lançamento de teste',
            'valor_total_centavos' => $total,
            'linhas' => $linhas,
        ]);
    }

    private function receita(int $centavos, string $data, string $conta = 'inter'): void
    {
        $this->lancar('receita', $data, $centavos, [
            ['conta_id' => $this->ids["conta_$conta"], 'valor_centavos' => $centavos],
            ['categoria_id' => $this->ids['categoria_salario'], 'valor_centavos' => -$centavos, 'competencia' => substr($data, 0, 8) . '01'],
        ]);
    }

    private function gasto(int $centavos, string $data, string $conta = 'inter'): void
    {
        $this->lancar('gasto', $data, $centavos, [
            ['conta_id' => $this->ids["conta_$conta"], 'valor_centavos' => -$centavos],
            ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => $centavos, 'competencia' => substr($data, 0, 8) . '01'],
        ]);
    }

    private function daMae(int $centavos, string $data): void
    {
        $this->lancar('movimento_terceiro', $data, abs($centavos), [
            ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => $centavos],
            ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -$centavos, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
        ]);
    }

    public function testGastosDivididosEntreContaECartao(): void
    {
        $this->receita(500000, '2027-05-02');
        $this->gasto(20000, '2027-05-03');
        (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => 15000,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => 1,
            'data' => new Date('2027-05-10'),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
        ]);

        $gastos = $this->painel()->gastos();

        $this->assertSame(35000, $gastos['total']);
        $this->assertSame(20000, $gastos['conta']);
        $this->assertSame([15000], array_column($gastos['cartoes'], 'valor'));
        $this->assertSame(500000, $gastos['receitas']);
        $this->assertNull($gastos['orcamento']);
        $this->assertFalse($gastos['vazio']);

        $cartoes = $this->painel()->cartoes();
        $this->assertSame('Exemplo', $cartoes[0]['nome']);
        $this->assertSame(15000, $cartoes[0]['compras']);
        $this->assertSame([['nome' => 'Categoria refeicao', 'icone' => null, 'cor' => 'cinza', 'total' => 15000]], $cartoes[0]['categorias']);
        $this->assertSame([['2027-06', 'aberta', 15000]], array_map(
            fn(array $fatura): array => [$fatura['mes']->format('Y-m'), $fatura['situacao'], $fatura['total']],
            $cartoes[0]['faturas'],
        ));
    }

    public function testMesSemNadaEVazio(): void
    {
        $this->assertTrue($this->painel()->gastos()['vazio']);
    }

    public function testBancoSoComOSeuDinheiro(): void
    {
        $this->receita(175000, '2027-05-02', 'bradesco');
        $this->gasto(15000, '2027-05-04', 'bradesco');
        $this->daMae(45000, '2027-04-20');
        $this->daMae(15000, '2027-05-05');
        $this->daMae(-28735, '2027-05-09');
        $this->receita(10000, '2027-04-02', 'bradesco');

        $bancos = $this->painel()->bancos((new SaldosDasContas())->resumo());

        $bradesco = array_values(array_filter($bancos, fn(array $banco): bool => $banco['conta']->id === $this->ids['conta_bradesco']))[0];
        $this->assertSame(175000 - 15000 + 10000, $bradesco['saldo']);
        $this->assertSame(175000, $bradesco['entrou']);
        $this->assertSame(15000, $bradesco['saiu']);
    }

    public function testInvestimentosSoComASuaParte(): void
    {
        $rendimentos = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'rendimento', 'nome' => 'Rendimentos']);
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'CDB Exemplo', 'banco' => 'bradesco']);
        $id = $this->inserir('investimentos', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'tipo' => 'cdb', 'resgate' => 'no_dia',
            'pessoa_conta_id' => $this->ids['conta_mae'], 'parte_pessoa' => 23,
        ]);
        $this->lancar('rendimento', '2027-05-10', 8000, [
            ['conta_id' => $conta, 'valor_centavos' => 8000],
            ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -1840, 'guardado_em_conta_id' => $conta],
            ['categoria_id' => $rendimentos, 'valor_centavos' => -6160, 'competencia' => '2027-05-01'],
        ]);
        $this->lancar('rendimento', '2027-04-10', 5000, [
            ['conta_id' => $conta, 'valor_centavos' => 5000],
            ['categoria_id' => $rendimentos, 'valor_centavos' => -5000, 'competencia' => '2027-04-01'],
        ]);

        $this->assertSame(
            ['total' => 11160, 'rendeu' => 6160, 'itens' => [['id' => $id, 'nome' => 'CDB Exemplo', 'banco' => 'bradesco', 'saldo' => 11160, 'rendeu' => 6160]]],
            $this->painel()->investimentos((new ListaDeInvestimentos())->ativos()),
        );
    }

    public function testOndeMaisGasteiDaMaiorParaAMenor(): void
    {
        $outra = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Mercado de teste']);
        $this->gasto(5000, '2027-05-03');
        $this->lancar('gasto', '2027-05-04', 12000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -12000],
            ['categoria_id' => $outra, 'valor_centavos' => 12000, 'competencia' => '2027-05-01'],
        ]);
        $this->inserir('orcamentos', ['perfil_id' => $this->ids['perfil_pessoal'], 'categoria_id' => $outra, 'a_partir_de' => '2027-01-01', 'limite_centavos' => 15000]);

        $lista = $this->painel()->ondeMaisGastei();

        $this->assertSame(['Mercado de teste', 'Categoria refeicao'], array_map(fn(array $item): string => $item['categoria']->nome, $lista));
        $this->assertSame([12000, 5000], array_column($lista, 'gasto'));
        $this->assertSame(80, $lista[0]['porcentagem']);
        $this->assertSame('atencao', $lista[0]['faixa']->value);
        $this->assertNull($lista[1]['limite']);
    }

    public function testPatrimonioComAsPartesEAEvolucao(): void
    {
        $this->receita(300000, '2027-01-05');
        $this->receita(100000, '2027-03-05');
        $this->daMae(50000, '2027-03-10');
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Aplicação de teste']);
        $this->lancar('aporte', '2027-04-02', 80000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -80000],
            ['conta_id' => $conta, 'valor_centavos' => 80000],
        ]);
        (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => 30000,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => 3,
            'data' => new Date('2027-05-10'),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
        ]);

        $patrimonio = $this->painel()->patrimonio((new SaldosDasContas())->resumo(), 80000);

        $this->assertSame(370000, $patrimonio['total']);
        $this->assertSame(
            [['nome' => 'Contas', 'valor' => 320000], ['nome' => 'Investimentos', 'valor' => 80000], ['nome' => 'Cartão Exemplo', 'valor' => -30000]],
            $patrimonio['partes'],
        );
        $this->assertSame(
            [['2027-01', 300000], ['2027-02', 300000], ['2027-03', 400000], ['2027-04', 400000], ['2027-05', 370000]],
            array_map(fn(array $mes): array => [$mes['mes']->format('Y-m'), $mes['valor']], $patrimonio['evolucao']),
        );
    }
    public function testPatrimonioSemAContaArquivada(): void
    {
        $this->receita(500000, '2027-01-05');
        $this->receita(20000, '2027-02-05', 'bradesco');
        $this->conexao->update('contas', ['arquivada_em' => '2027-03-01 10:00:00'], ['id' => $this->ids['conta_bradesco']]);

        $patrimonio = $this->painel()->patrimonio((new SaldosDasContas())->resumo(), 0);

        $this->assertSame(500000, $patrimonio['total']);
        $this->assertSame([['nome' => 'Contas', 'valor' => 500000], ['nome' => 'Investimentos', 'valor' => 0]], $patrimonio['partes']);
    }

    public function testPainelDoCartaoMostraAFaturaAtrasadaDeMesesAtras(): void
    {
        (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => 25000,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => 1,
            'data' => new Date('2027-02-20'),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
        ]);

        $faturas = $this->painel()->cartoes()[0]['faturas'];

        $this->assertSame(
            [['2027-03', 'atrasada', 25000], ['2027-06', 'aberta', 0]],
            array_map(fn(array $fatura): array => [$fatura['mes']->format('Y-m'), $fatura['situacao'], $fatura['falta']], $faturas),
        );
    }

    public function testBancoDizQuantoEstaInvestidoNele(): void
    {
        $this->conexao->update('contas', ['banco' => 'bradesco'], ['id' => $this->ids['conta_bradesco']]);
        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Aplicação', 'banco' => 'bradesco']);
        $this->receita(20000, '2027-05-03', 'bradesco');
        $this->lancar('aporte', '2027-05-04', 15000, [
            ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -15000],
            ['conta_id' => $aplicacao, 'valor_centavos' => 15000],
        ]);

        $bancos = $this->painel()->bancos((new SaldosDasContas())->resumo());
        $bradesco = array_values(array_filter($bancos, fn(array $banco): bool => $banco['conta']->id === $this->ids['conta_bradesco']))[0];

        $this->assertSame([5000, 15000], [$bradesco['saldo'], $bradesco['investido']]);
    }

    public function testGastosTrazemOInvestidoSeparado(): void
    {
        $this->gasto(5000, '2027-05-03');
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Aplicação de teste']);
        $this->lancar('aporte', '2027-05-02', 80000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -80000],
            ['conta_id' => $conta, 'valor_centavos' => 80000],
        ]);

        $gastos = $this->painel()->gastos();

        $this->assertSame([5000, 80000], [$gastos['total'], $gastos['investido']]);
        $this->assertSame([['nome' => 'Aplicação de teste', 'valor' => 80000]], $gastos['investimentos']);
        $this->assertSame([5000], array_column($this->painel()->ondeMaisGastei(), 'gasto'));
    }

    public function testOndeMaisGasteiNaoRepeteASubcategoria(): void
    {
        $refeicao = $this->ids['categoria_refeicao'];
        $lanches = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'categoria_pai_id' => $refeicao, 'grupo' => 'gasto', 'nome' => 'Lanches']);
        $this->gasto(5000, '2027-05-03');
        $this->lancar('gasto', '2027-05-04', 2000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -2000],
            ['categoria_id' => $lanches, 'valor_centavos' => 2000, 'competencia' => '2027-05-01'],
        ]);
        $limite = fn(int $categoria): int => $this->inserir('orcamentos', ['perfil_id' => $this->ids['perfil_pessoal'], 'categoria_id' => $categoria, 'a_partir_de' => '2027-01-01', 'limite_centavos' => 10000]);
        $lista = fn(): array => array_map(fn(array $item): array => [$item['nome'], $item['gasto']], $this->painel()->ondeMaisGastei());

        $limite($lanches);
        $this->assertSame([['Categoria refeicao', 7000]], $lista());

        $limite($refeicao);
        $this->assertSame([['Categoria refeicao', 7000]], $lista());
    }
}
