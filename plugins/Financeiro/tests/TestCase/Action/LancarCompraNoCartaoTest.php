<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;

/**
 * Compra no cartão (HU-16): à vista ou parcelada, cada parcela na fatura do seu mês e no gasto
 * do seu mês (D1). Cartão de exemplo: fecha dia 8, vence dia 16. Dados fictícios.
 */
class LancarCompraNoCartaoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private int $cartao;

    private int $contaDoCartao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->contaDoCartao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $this->cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $this->contaDoCartao,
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

    /**
     * @return array<string, mixed>
     */
    private function compra(array $troca = []): array
    {
        return $troca + [
            'valor_centavos' => 10000,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => 1,
            'data' => new Date('2027-05-14'),
            'descricao' => 'Compra de exemplo',
            'chave_envio' => self::chave(31),
        ];
    }

    private function acao(): LancarCompraNoCartao
    {
        return new LancarCompraNoCartao(new GravarLancamento(new Date('2027-05-14'), $this->ids['usuario']));
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function linhas(int $lancamento): array
    {
        $linhas = $this->conexao->execute(
            'SELECT l.conta_id, l.categoria_id, l.valor_centavos, l.competencia, l.parcela, f.mes AS fatura
             FROM linhas_lancamento l LEFT JOIN faturas f ON f.id = l.fatura_id
             WHERE l.lancamento_id = ? ORDER BY l.parcela, l.categoria_id IS NULL',
            [$lancamento],
        )->fetchAll('assoc');

        return array_map(fn(array $linha): array => array_map(fn($valor): ?string => $valor === null ? null : (string)$valor, $linha), $linhas);
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function faturas(): array
    {
        return $this->conexao->execute(
            'SELECT mes, fecha_em, vence_em FROM faturas WHERE cartao_id = ? ORDER BY mes',
            [$this->cartao],
        )->fetchAll('assoc');
    }

    public function testAVistaEntraNaFaturaDoCicloEConstaNoGastoDoMes(): void
    {
        $lancamento = $this->acao()->executar($this->compra());

        $this->assertSame('compra_cartao', $lancamento->tipo);
        $this->assertSame(10000, $lancamento->valor_total_centavos);
        $this->assertSame(1, $lancamento->parcelas);
        $this->assertSame([
            ['conta_id' => null, 'categoria_id' => (string)$this->ids['categoria_refeicao'], 'valor_centavos' => '10000', 'competencia' => '2027-05-01', 'parcela' => null, 'fatura' => null],
            ['conta_id' => (string)$this->contaDoCartao, 'categoria_id' => null, 'valor_centavos' => '-10000', 'competencia' => null, 'parcela' => null, 'fatura' => '2027-06-01'],
        ], $this->linhas($lancamento->id));
        $this->assertSame([['mes' => '2027-06-01', 'fecha_em' => '2027-06-08', 'vence_em' => '2027-06-16']], $this->faturas());
        $this->assertSame(0, $this->saldo('inter'));
    }

    public function testParceladoDivideOsCentavosEPoeUmaParcelaPorFatura(): void
    {
        $lancamento = $this->acao()->executar($this->compra(['parcelas' => 3]));

        $this->assertSame(3, $lancamento->parcelas);
        $this->assertSame(10000, $lancamento->valor_total_centavos);
        $resumo = array_map(fn(array $linha): array => [$linha['parcela'], $linha['valor_centavos'], $linha['competencia'] ?? $linha['fatura']], $this->linhas($lancamento->id));
        $this->assertSame([
            ['1', '3334', '2027-05-01'], ['1', '-3334', '2027-06-01'],
            ['2', '3333', '2027-06-01'], ['2', '-3333', '2027-07-01'],
            ['3', '3333', '2027-07-01'], ['3', '-3333', '2027-08-01'],
        ], $resumo);
        $this->assertSame(['2027-06-01', '2027-07-01', '2027-08-01'], array_column($this->faturas(), 'mes'));
    }

    public function testFaturaQueJaExisteEReaproveitada(): void
    {
        $this->acao()->executar($this->compra(['parcelas' => 2]));
        $this->acao()->executar($this->compra(['chave_envio' => self::chave(32), 'data' => new Date('2027-05-10')]));

        $this->assertSame(['2027-06-01', '2027-07-01'], array_column($this->faturas(), 'mes'));
    }

    public function testEnvioRepetidoNaoDeixaFaturaCriada(): void
    {
        (new GravarLancamento(new Date('2027-05-14')))->criar($this->despesa(8200, 'inter', 33));

        try {
            $this->acao()->executar($this->compra(['chave_envio' => self::chave(33)]));
            $this->fail('Gravou duas vezes');
        } catch (EnvioRepetidoException) {
            $this->assertSame([], $this->faturas());
        }
    }

    public function testCartaoArquivadoOuDeOutroPerfilERecusado(): void
    {
        $contaVr = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'cartao', 'nome' => 'Cartão da empresa']);
        $cartaoVr = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $contaVr, 'limite_centavos' => 100, 'dia_fechamento' => 1, 'dia_vencimento' => 9]);
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-01 10:00:00'], ['id' => $this->contaDoCartao]);

        foreach ([$this->cartao, $cartaoVr] as $numero => $cartao) {
            try {
                $this->acao()->executar($this->compra(['cartao_id' => $cartao, 'chave_envio' => self::chave(40 + $numero)]));
                $this->fail("Aceitou o cartão $cartao");
            } catch (LancamentoRecusadoException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $this->contar('faturas'));
    }

    public function testParcelasForaDe1A48SaoRecusadas(): void
    {
        foreach ([0, 49] as $parcelas) {
            try {
                $this->acao()->executar($this->compra(['parcelas' => $parcelas]));
                $this->fail("Aceitou $parcelas parcelas");
            } catch (LancamentoRecusadoException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $this->contar('lancamentos'));
    }

    /**
     * HU-36 (A3): compra de R$ 300,00 em 3x em que R$ 100,00 são da mãe. Cada parcela vai
     * inteira para a fatura, a categoria fica só com a sua parte, e a mãe deve os R$ 100,00.
     */
    public function testParceladaDivididaComAMae(): void
    {
        $lancamento = $this->acao()->executar($this->compra([
            'valor_centavos' => 30000,
            'parcelas' => 3,
            'pessoa_id' => $this->ids['conta_mae'],
            'parte_centavos' => 10000,
        ]));

        $categoria = array_values(array_filter($this->linhas($lancamento->id), fn(array $linha): bool => $linha['categoria_id'] !== null));
        $this->assertSame(['6666', '6667', '6667'], array_column($categoria, 'valor_centavos'));
        $this->assertSame(10000, $this->saldo('mae'));
        $this->assertSame('-30000', (string)$this->conexao->execute('SELECT SUM(valor_centavos) FROM linhas_lancamento WHERE conta_id = ?', [$this->contaDoCartao])->fetchColumn(0));
    }
}
