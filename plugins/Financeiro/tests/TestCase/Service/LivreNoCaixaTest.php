<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\LivreNoCaixa;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Livre no caixa da empresa (HU-33 F2 e F4): saldo − pagamentos pendentes até o fim do mês,
 * inclusive atrasados − separado para impostos − faturas do cartão. Valores fictícios.
 */
class LivreNoCaixaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private Date $hoje;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->hoje = new Date('2027-05-14');
        $vr = $this->ids['perfil_vr'];
        $this->ids['conta_socio'] = $this->inserir('contas', ['perfil_id' => $vr, 'tipo' => 'socio', 'nome' => 'Sócio']);
        $this->ids['categoria_vr'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'gasto', 'nome' => 'Contabilidade']);
        $this->ids['categoria_entrada_vr'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'entrada', 'nome' => 'Projetos']);
        PerfilAberto::definir($vr);
        (new GravarLancamento($this->hoje, $this->ids['usuario']))->criar([
            'chave_envio' => self::chave(50),
            'tipo' => 'receita',
            'data' => '2027-05-02',
            'descricao' => 'Entrada de teste',
            'valor_total_centavos' => 100000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_vr'], 'valor_centavos' => 100000],
                ['categoria_id' => $this->ids['categoria_entrada_vr'], 'valor_centavos' => -100000, 'competencia' => '2027-05-01'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function conta(string $vence, int $valor, ?int $lancamento = null, ?string $cancelada = null): void
    {
        $this->inserir('contas_a_pagar', [
            'perfil_id' => $this->ids['perfil_vr'],
            'nome' => 'Conta de teste ' . $vence,
            'categoria_id' => $this->ids['categoria_vr'],
            'conta_id' => $this->ids['conta_vr'],
            'valor_centavos' => $valor,
            'competencia' => substr($vence, 0, 8) . '01',
            'vence_em' => $vence,
            'lancamento_id' => $lancamento,
            'cancelada_em' => $cancelada,
        ]);
    }

    public function testSemNadaSeparadoOLivreEOSaldo(): void
    {
        $livre = (new LivreNoCaixa())->ler($this->hoje);

        $this->assertSame(['saldo' => 100000, 'pagamentos' => 0, 'impostos' => 0, 'faturas' => 0, 'livre' => 100000], $livre);
    }

    public function testDescontaPendentesAtrasadosImpostosEFatura(): void
    {
        $this->conta('2027-05-20', 30000);
        $this->conta('2027-04-28', 5000);
        $this->conta('2027-06-05', 7000);
        $this->conta('2027-05-25', 9000, cancelada: '2027-05-10 10:00:00');
        $this->inserir('reservas', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $this->ids['conta_vr'], 'nome' => 'Impostos', 'valor_centavos' => 10000]);

        $livre = (new LivreNoCaixa())->ler($this->hoje);

        $this->assertSame(['saldo' => 100000, 'pagamentos' => 35000, 'impostos' => 10000, 'faturas' => 0, 'livre' => 55000], $livre);
    }

    public function testContaPagaNaoDesconta(): void
    {
        $id = (int)$this->conexao->execute('SELECT id FROM lancamentos LIMIT 1')->fetchColumn(0);
        $this->conta('2027-05-20', 30000, $id);

        $this->assertSame(0, (new LivreNoCaixa())->ler($this->hoje)['pagamentos']);
    }

    public function testFaturaDoCartaoDesconta(): void
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'cartao', 'nome' => 'Cartão da empresa']);
        $cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $conta, 'limite_centavos' => 0,
            'dia_fechamento' => 5, 'dia_vencimento' => 12, 'conta_pagamento_id' => $this->ids['conta_vr'],
        ]);
        $fatura = $this->inserir('faturas', ['perfil_id' => $this->ids['perfil_vr'], 'cartao_id' => $cartao, 'mes' => '2027-06-01', 'fecha_em' => '2027-06-05', 'vence_em' => '2027-06-12']);
        (new GravarLancamento($this->hoje, $this->ids['usuario']))->criar([
            'chave_envio' => self::chave(51),
            'tipo' => 'compra_cartao',
            'data' => '2027-05-10',
            'descricao' => 'Compra de teste',
            'parcelas' => 1,
            'valor_total_centavos' => 20000,
            'linhas' => [
                ['categoria_id' => $this->ids['categoria_vr'], 'valor_centavos' => 20000, 'competencia' => '2027-05-01'],
                ['conta_id' => $conta, 'valor_centavos' => -20000, 'fatura_id' => $fatura],
            ],
        ]);

        $livre = (new LivreNoCaixa())->ler($this->hoje);

        $this->assertSame(20000, $livre['faturas']);
        $this->assertSame(80000, $livre['livre']);
    }

    public function testNegativoAparece(): void
    {
        $this->conta('2027-05-20', 150000);

        $this->assertSame(-50000, (new LivreNoCaixa())->ler($this->hoje)['livre']);
    }

    public function testNaoContaOOutroPerfil(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $this->conexao->insert('contas_a_pagar', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'nome' => 'Do pessoal', 'categoria_id' => $this->ids['categoria_refeicao'],
            'valor_centavos' => 99900, 'competencia' => '2027-05-01', 'vence_em' => '2027-05-20',
        ]);
        PerfilAberto::definir($this->ids['perfil_vr']);

        $this->assertSame(0, (new LivreNoCaixa())->ler($this->hoje)['pagamentos']);
    }
}
