<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\ReceberDeVolta;
use Financeiro\Service\Relatorio;
use Financeiro\Service\SaldosDasContas;

/**
 * Receber de volta (HU-36): o estorno e o reembolso abatem a categoria original, e a pessoa que
 * devolve a parte dela abate o que ela deve. Nada disso é receita. Dados fictícios.
 */
class ReceberDeVoltaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private int $chaves = 70;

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

    private function gravar(): GravarLancamento
    {
        return new GravarLancamento(new Date('2027-05-20'), $this->ids['usuario']);
    }

    private function gasto(int $valor = 30000, int $parte = 0): int
    {
        return (new LancarGasto($this->gravar()))->executar([
            'valor_centavos' => $valor,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-14'),
            'descricao' => null,
            'chave_envio' => self::chave($this->chaves++),
            'pessoa_id' => $parte > 0 ? $this->ids['conta_mae'] : null,
            'parte_centavos' => $parte,
        ])->id;
    }

    /**
     * @param array<string, mixed> $troca
     */
    private function devolver(int $gasto, array $troca = []): void
    {
        (new ReceberDeVolta($this->gravar()))->executar($gasto, $troca + [
            'valor_centavos' => 10000,
            'data' => new Date('2027-05-20'),
            'descricao' => null,
            'chave_envio' => self::chave($this->chaves++),
            'pessoa_id' => null,
            'conta_id' => $this->ids['conta_inter'],
        ]);
    }

    private function naCategoria(): int
    {
        return (int)$this->conexao->execute(
            'SELECT COALESCE(SUM(l.valor_centavos), 0) FROM linhas_lancamento l
             JOIN lancamentos x ON x.id = l.lancamento_id AND x.deleted_at IS NULL
             WHERE l.categoria_id = ?',
            [$this->ids['categoria_refeicao']],
        )->fetchColumn(0);
    }

    public function testEstornoAbateACategoriaENaoEReceita(): void
    {
        $gasto = $this->gasto();
        $this->devolver($gasto);

        $this->assertSame(-20000, $this->saldo('inter'));
        $this->assertSame(20000, $this->naCategoria());
        $estorno = $this->conexao->execute('SELECT tipo FROM lancamentos ORDER BY id DESC LIMIT 1')->fetchColumn(0);
        $this->assertSame('estorno', $estorno);
        // Nenhuma linha de categoria de entrada: não é receita.
        $this->assertSame(0, (int)$this->conexao->execute(
            'SELECT COUNT(*) FROM linhas_lancamento WHERE categoria_id = ?',
            [$this->ids['categoria_salario']],
        )->fetchColumn(0));
    }

    public function testNoRelatorioOEstornoAbateADespesaEADevolucaoDelaNaoEReceita(): void
    {
        $gasto = $this->gasto(30000, 10000);
        $this->devolver($gasto, ['valor_centavos' => 5000]);
        $this->devolver($gasto, ['pessoa_id' => $this->ids['conta_mae'], 'valor_centavos' => 10000]);

        $relatorio = (new Relatorio(new Date('2027-05-20')))->doMes(new Date('2027-05-01'));

        $this->assertSame(15000, $relatorio['despesas']);
        $this->assertSame(0, $relatorio['receitas']);
        $this->assertSame([15000], array_column($relatorio['categorias'], 'valor'));
    }

    public function testEstornoMaiorQueOGastoRecusado(): void
    {
        $gasto = $this->gasto(30000, 10000);

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Maior que o gasto: R$ 200,00.');
        $this->devolver($gasto, ['valor_centavos' => 20001]);
    }

    public function testAPessoaDevolveAParteDela(): void
    {
        $gasto = $this->gasto(30000, 10000);
        $this->assertSame(10000, (new SaldosDasContas())->aReceber($this->ids['conta_mae']));

        $this->devolver($gasto, ['pessoa_id' => $this->ids['conta_mae'], 'valor_centavos' => 4000]);

        $this->assertSame(6000, (new SaldosDasContas())->aReceber($this->ids['conta_mae']));
        $this->assertSame(-26000, $this->saldo('inter'));
        // A categoria fica com a sua parte: a devolução dela não é receita nem abate o gasto.
        $this->assertSame(20000, $this->naCategoria());
        $this->assertSame('reembolso', $this->conexao->execute('SELECT tipo FROM lancamentos ORDER BY id DESC LIMIT 1')->fetchColumn(0));
    }

    public function testAPessoaNaoDevolveMaisDoQueDeve(): void
    {
        $gasto = $this->gasto(30000, 10000);

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Maior que o que Conta mae deve: R$ 100,00.');
        $this->devolver($gasto, ['pessoa_id' => $this->ids['conta_mae'], 'valor_centavos' => 10001]);
    }

    public function testSemDivisaoAPessoaNaoDevolve(): void
    {
        $gasto = $this->gasto();

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Este gasto não foi dividido com esta pessoa.');
        $this->devolver($gasto, ['pessoa_id' => $this->ids['conta_mae']]);
    }

    public function testSoGastoRecebeDeVolta(): void
    {
        $this->inserir('lancamentos', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'chave_envio' => self::chave(5), 'tipo' => 'transferencia',
            'data' => '2027-05-14', 'valor_total_centavos' => 0, 'versao' => 1,
        ]);
        $id = (int)$this->conexao->execute('SELECT MAX(id) FROM lancamentos')->fetchColumn(0);

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Só um gasto recebe de volta.');
        $this->devolver($id);
    }

    public function testEstornoNoCartaoAbateAFaturaAberta(): void
    {
        $contaDoCartao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $contaDoCartao, 'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 900000, 'dia_fechamento' => 8, 'dia_vencimento' => 16,
        ]);
        $compra = (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => 30000, 'categoria_id' => $this->ids['categoria_refeicao'], 'cartao_id' => $cartao,
            'parcelas' => 3, 'data' => new Date('2027-05-14'), 'descricao' => null, 'chave_envio' => self::chave(60),
        ])->id;

        $this->devolver($compra, ['conta_id' => null]);

        $linha = $this->conexao->execute(
            'SELECT l.valor_centavos, f.mes FROM linhas_lancamento l JOIN faturas f ON f.id = l.fatura_id
             WHERE l.lancamento_id = (SELECT MAX(id) FROM lancamentos)',
        )->fetch('assoc');
        // 20/05 com fechamento no dia 8: a fatura de junho.
        $this->assertSame(['valor_centavos' => 10000, 'mes' => '2027-06-01'], $linha);
        $this->assertSame(20000, $this->naCategoria());
    }

    public function testGastoNoBancoNaoVaiParaOCartao(): void
    {
        $gasto = $this->gasto();

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Escolha em qual conta o dinheiro entrou.');
        $this->devolver($gasto, ['conta_id' => null]);
    }

    public function testCorrigirOValorRecebidoDeVolta(): void
    {
        $gasto = $this->gasto(30000, 10000);
        $this->devolver($gasto, ['pessoa_id' => $this->ids['conta_mae'], 'valor_centavos' => 400]);
        $reembolso = (int)$this->conexao->execute('SELECT MAX(id) FROM lancamentos')->fetchColumn(0);
        $this->devolver($gasto, ['valor_centavos' => 500]);
        $estorno = (int)$this->conexao->execute('SELECT MAX(id) FROM lancamentos')->fetchColumn(0);
        $receber = new ReceberDeVolta($this->gravar());

        $receber->editarValor($reembolso, 1, 4000);
        $receber->editarValor($estorno, 1, 5000);

        $this->assertSame(6000, (new SaldosDasContas())->aReceber($this->ids['conta_mae']));
        $this->assertSame(-30000 + 4000 + 5000, $this->saldo('inter'));
        $this->assertSame(20000 - 5000, $this->naCategoria());
        $this->expectExceptionMessage('Maior que o que Conta mae deve: R$ 100,00.');
        (new ReceberDeVolta($this->gravar()))->editarValor($reembolso, 2, 10001);
    }
}
