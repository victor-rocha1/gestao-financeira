<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\PagarConta;
use Financeiro\Action\PagarFatura;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\CalculadoraDinheiroLivre;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Dinheiro livre do Pessoal (HU-35 D1; Arquitetura, "Dinheiro livre"). O cenário é o exemplo
 * da Arquitetura: 5.000 nas contas, 1.000 de reserva, 800 de fatura fechada, 600 de fatura em
 * curso e 900 de contas pendentes dão 1.700 livres. Cartão de exemplo: fecha dia 8, vence dia
 * 16. Hoje é 14 de maio de 2027. Valores fictícios.
 */
class CalculadoraDinheiroLivreTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-05-14';

    private int $cartao;

    private int $envio = 80;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão Exemplo']);
        $this->cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 900000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
        $this->receita(500000);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function gravar(): GravarLancamento
    {
        return new GravarLancamento(new Date(self::HOJE), $this->ids['usuario']);
    }

    private function receita(int $centavos, string $conta = 'inter'): void
    {
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'receita',
            'data' => '2027-05-02',
            'descricao' => 'Entrada de teste',
            'valor_total_centavos' => $centavos,
            'linhas' => [
                ['conta_id' => $this->ids["conta_$conta"], 'valor_centavos' => $centavos],
                ['categoria_id' => $this->ids['categoria_salario'], 'valor_centavos' => -$centavos, 'competencia' => '2027-05-01'],
            ],
        ]);
    }

    private function comprar(int $centavos, string $data, int $parcelas = 1): void
    {
        (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => $parcelas,
            'data' => new Date($data),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
        ]);
    }

    private function contaAvulsa(int $centavos, string $vence): int
    {
        return $this->inserir('contas_a_pagar', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'nome' => 'Conta de teste',
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'valor_centavos' => $centavos,
            'competencia' => substr($vence, 0, 8) . '01',
            'vence_em' => $vence,
        ]);
    }

    /**
     * O exemplo da Arquitetura, sem pagar nada ainda.
     */
    private function exemplo(): int
    {
        $this->inserir('reservas', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $this->ids['conta_inter'], 'nome' => 'Seguro do carro', 'valor_centavos' => 100000]);
        $this->comprar(80000, '2027-04-20');
        $this->comprar(60000, '2027-05-10');

        return $this->contaAvulsa(90000, '2027-05-20');
    }

    private function ler(): array
    {
        return (new CalculadoraDinheiroLivre())->ler(new Date(self::HOJE));
    }

    public function testOExemploDaArquiteturaDa1700(): void
    {
        $this->exemplo();

        $livre = $this->ler();

        $this->assertSame(500000, $livre['recursos']);
        $this->assertSame(['total' => 100000, 'nomes' => ['Seguro do carro']], $livre['reservas']);
        $this->assertSame(90000, $livre['pendentes']);
        $this->assertCount(1, $livre['faturas']);
        $this->assertSame('Exemplo', $livre['faturas'][0]['nome']);
        $this->assertSame(140000, $livre['faturas'][0]['total']);
        $this->assertSame(
            [['2027-05', 'fechada', 80000], ['2027-06', 'aberta', 60000]],
            array_map(fn(array $fatura): array => [$fatura['mes']->format('Y-m'), $fatura['situacao'], $fatura['falta']], $livre['faturas'][0]['faturas']),
        );
        $this->assertSame(170000, $livre['livre']);
    }

    public function testQuitarAlgoJaPrevistoNaoMudaOLivre(): void
    {
        $avulsa = $this->exemplo();

        (new PagarFatura($this->gravar()))->executar($this->cartao, new Date('2027-05-01'), [
            'valor_centavos' => 80000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date(self::HOJE),
            'juros_centavos' => 0,
            'juros_categoria_id' => null,
            'chave_envio' => self::chave($this->envio++),
        ]);
        $depoisDaFatura = $this->ler();
        $this->assertSame(420000, $depoisDaFatura['recursos']);
        $this->assertSame(60000, $depoisDaFatura['faturas'][0]['total']);
        $this->assertSame(170000, $depoisDaFatura['livre']);

        (new PagarConta($this->gravar(), new Date(self::HOJE)))->pagarAvulsa($avulsa, [
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date(self::HOJE),
            'chave_envio' => self::chave($this->envio++),
        ]);
        $depoisDaConta = $this->ler();
        $this->assertSame(330000, $depoisDaConta['recursos']);
        $this->assertSame(0, $depoisDaConta['pendentes']);
        $this->assertSame(170000, $depoisDaConta['livre']);
    }

    public function testContaDoMesSeguinteNaoDescontaEVaiParaOAdiante(): void
    {
        $this->contaAvulsa(25000, '2027-06-03');

        $livre = $this->ler();

        $this->assertSame(0, $livre['pendentes']);
        $this->assertSame(500000, $livre['livre']);
        $this->assertSame(25000, $livre['adiante'][0]['contas']);
        $this->assertSame('2027-06', $livre['adiante'][0]['mes']->format('Y-m'));
    }

    public function testParcelasDasFaturasSeguintesFicamNoComprometidoAdiante(): void
    {
        $this->comprar(30000, '2027-05-10', 3);

        $livre = $this->ler();

        // Só a parcela da fatura em curso sai do livre.
        $this->assertSame(10000, $livre['faturas'][0]['total']);
        $this->assertSame(490000, $livre['livre']);
        $this->assertCount(5, $livre['adiante']);
        $this->assertSame(
            [['2027-06', 0], ['2027-07', 10000], ['2027-08', 10000], ['2027-09', 0], ['2027-10', 0]],
            array_map(fn(array $mes): array => [$mes['mes']->format('Y-m'), $mes['total']], $livre['adiante']),
        );
        $this->assertSame([['nome' => 'Exemplo', 'valor' => 10000]], $livre['adiante'][1]['cartoes']);
        // A fatura de junho, em curso, vence no mês que vem e já saiu do livre.
        $this->assertSame('Exemplo', $livre['descontadas'][0]['nome']);
        $this->assertSame('2027-06', $livre['descontadas'][0]['mes']->format('Y-m'));
    }

    public function testContaFixaPendenteDescontaEApareceNosProximosMeses(): void
    {
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'tipo' => 'conta_fixa',
            'nome' => 'Internet de teste',
            'valor_centavos' => 12000,
            'dia_vencimento' => 15,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'inicia_em' => '2027-05-01',
            'created_at' => '2027-05-01 09:00:00',
        ]);

        $livre = $this->ler();

        $this->assertSame(12000, $livre['pendentes']);
        $this->assertSame(488000, $livre['livre']);
        $this->assertSame([12000, 12000, 12000, 12000, 12000], array_column($livre['adiante'], 'contas'));
    }

    public function testDinheiroDaPessoaNasContasSaiDoLivre(): void
    {
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'movimento_terceiro',
            'data' => '2027-05-03',
            'descricao' => 'Dinheiro da mãe',
            'valor_total_centavos' => 30000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => 30000],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -30000, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
            ],
        ]);

        $livre = $this->ler();

        $this->assertSame(500000, $livre['recursos'], 'Só o seu, sem o dela.');
        $this->assertSame(500000, $livre['livre']);
    }

    public function testInvestimentoNuncaEntraNoLivre(): void
    {
        $cadastrar = new CadastrarInvestimento($this->gravar(), new Date(self::HOJE), $this->ids['usuario']);
        $investimento = $cadastrar->criar(['nome' => 'Aplicação de resgate no dia', 'banco' => 'inter', 'tipo' => 'cdb', 'objetivo_id' => '',
            'resgate' => 'no_dia', 'vence_em' => '', 'conta_origem_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-10',
            'valor' => '1.000,00', 'chave_envio' => self::chave($this->envio++)]);
        // A marca antiga, de quando dava para somar a aplicação, não vale mais.
        $this->conexao->update('contas', ['entra_no_livre' => 1], ['id' => $investimento->conta_id]);

        $livre = $this->ler();

        $this->assertSame(400000, $livre['recursos']);
        $this->assertSame(400000, $livre['livre']);
    }

    public function testLivreNegativo(): void
    {
        $this->contaAvulsa(650000, '2027-05-25');

        $this->assertSame(-150000, $this->ler()['livre']);
    }

    public function testPrazoDoQuintoDiaUtilOuDoFimDoMes(): void
    {
        $livre = $this->ler();
        $this->assertTrue($livre['quinto_dia_util']);
        $this->assertSame('2027-06-07', $livre['ate']->format('Y-m-d'));

        $this->conexao->update('perfis', ['livre_ate' => 'fim_do_mes'], ['id' => $this->ids['perfil_pessoal']]);
        $livre = $this->ler();
        $this->assertFalse($livre['quinto_dia_util']);
        $this->assertSame('2027-05-31', $livre['ate']->format('Y-m-d'));
    }

    public function testNaoContaOOutroPerfil(): void
    {
        PerfilAberto::definir($this->ids['perfil_vr']);

        $livre = $this->ler();

        $this->assertSame(0, $livre['recursos']);
        $this->assertSame([], $livre['faturas']);
    }
    private function internet(): int
    {
        return $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'tipo' => 'conta_fixa',
            'nome' => 'Internet de teste',
            'valor_centavos' => 12000,
            'dia_vencimento' => 15,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'inicia_em' => '2027-05-01',
            'created_at' => '2027-05-01 09:00:00',
        ]);
    }

    public function testContaFixaPagaPeloLancarDeOutroBancoNaoMudaOLivre(): void
    {
        $this->receita(50000, 'bradesco');
        $this->internet();
        $antes = $this->ler()['livre'];

        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'gasto',
            'data' => '2027-05-14',
            'descricao' => 'Internet paga pelo Bradesco',
            'valor_total_centavos' => 12000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -12000],
                ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => 12000, 'competencia' => '2027-05-01'],
            ],
        ]);

        $depois = $this->ler();
        $this->assertSame(0, $depois['pendentes']);
        $this->assertSame($antes, $depois['livre']);
    }

    public function testJaPagueiDaContaFixaNaoMudaOLivre(): void
    {
        $internet = $this->internet();
        $antes = $this->ler()['livre'];

        (new PagarConta($this->gravar(), new Date(self::HOJE)))->pagar($internet, [
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date(self::HOJE),
            'chave_envio' => self::chave($this->envio++),
        ]);

        $this->assertSame($antes, $this->ler()['livre']);
    }

    public function testPagamentoParcialComJurosSoTiraOsJuros(): void
    {
        $this->exemplo();
        $antes = $this->ler()['livre'];

        $juros = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Juros de teste']);
        (new PagarFatura($this->gravar()))->executar($this->cartao, new Date('2027-05-01'), [
            'valor_centavos' => 50000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date(self::HOJE),
            'juros_centavos' => 2000,
            'juros_categoria_id' => $juros,
            'chave_envio' => self::chave($this->envio++),
        ]);

        $depois = $this->ler();
        // O restante de 300 passa para a fatura em curso, que fica com 600 + 300 + 20 de juros.
        $this->assertSame([['2027-06', 92000]], array_map(fn(array $fatura): array => [$fatura['mes']->format('Y-m'), $fatura['falta']], $depois['faturas'][0]['faturas']));
        $this->assertSame($antes - 2000, $depois['livre']);
    }

    public function testAplicacaoComParteDaPessoaNaoEntraNoLivre(): void
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Aplicação dividida']);
        $this->inserir('investimentos', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'tipo' => 'cdb', 'resgate' => 'no_dia',
            'pessoa_conta_id' => $this->ids['conta_mae'], 'parte_pessoa' => 50,
        ]);
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'aporte',
            'data' => '2027-05-04',
            'valor_total_centavos' => 40000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -20000],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -20000, 'guardado_em_conta_id' => $conta],
                ['conta_id' => $conta, 'valor_centavos' => 40000],
            ],
        ]);

        $livre = $this->ler();

        // Os 200 que ele aplicou saíram da conta; a parte dela na aplicação não está nos bancos.
        $this->assertSame(480000, $livre['recursos']);
        $this->assertSame(480000, $livre['livre']);
    }

    public function testReservaDeContaArquivadaNaoDesconta(): void
    {
        $arquivada = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'banco', 'nome' => 'Conta antiga', 'arquivada_em' => '2027-04-01 10:00:00']);
        $this->inserir('reservas', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $arquivada, 'nome' => 'Impostos', 'valor_centavos' => 30000]);

        $livre = $this->ler();

        $this->assertSame(0, $livre['reservas']['total']);
        $this->assertSame(500000, $livre['livre']);
    }

    public function testGuardarOPlanejadoDoMesNaoMudaOLivre(): void
    {
        $cadastrar = new CadastrarInvestimento($this->gravar(), new Date(self::HOJE), $this->ids['usuario']);
        $investimento = $cadastrar->criar(['nome' => 'Aplicação de teste', 'banco' => 'inter', 'tipo' => 'cdb', 'objetivo_id' => '',
            'resgate' => 'no_dia', 'vence_em' => '', 'valor' => '', 'chave_envio' => self::chave($this->envio++)]);
        $this->assertSame([], $investimento->getErrors());
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'tipo' => 'aplicacao',
            'nome' => 'Guardar todo mês',
            'valor_centavos' => 30000,
            'dia_vencimento' => 20,
            'investimento_id' => $investimento->id,
            'inicia_em' => '2027-05-01',
            'created_at' => '2027-05-01 09:00:00',
        ]);

        $antes = $this->ler();
        $this->assertSame([30000, 0, 470000], [$antes['guardar'], $antes['pendentes'], $antes['livre']]);

        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'aporte',
            'data' => '2027-05-12',
            'valor_total_centavos' => 30000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -30000],
                ['conta_id' => $investimento->conta_id, 'valor_centavos' => 30000],
            ],
        ]);

        $depois = $this->ler();
        $this->assertSame([0, 470000], [$depois['guardar'], $depois['livre']]);
    }
}
