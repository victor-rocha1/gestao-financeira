<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Faturas de um cartão (HU-16): a prévia de "Como ficam as faturas" no Lançar. Cartão de
 * exemplo: fecha dia 8, vence dia 16. Dados fictícios.
 */
class FaturasDoCartaoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private int $cartao;

    private int $envio = 60;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $this->cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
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

    private function comprar(int $centavos, int $parcelas, string $data): int
    {
        return (new LancarCompraNoCartao(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => $parcelas,
            'data' => new Date($data),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    public function testPreviaSomaAParcelaAoQueAFaturaJaTem(): void
    {
        $this->comprar(31890, 1, '2027-05-10');
        $this->comprar(156000, 2, '2027-05-10');

        $previa = (new FaturasDoCartao())->previa($this->cartao, new Date('2027-05-14'), 120000, 10);

        $this->assertCount(10, $previa['faturas']);
        $this->assertSame(
            ['mes' => '2027-06-01', 'vence_em' => '2027-06-16', 'atual' => 109890, 'depois' => 121890],
            $this->texto($previa['faturas'][0]),
        );
        $this->assertSame(
            ['mes' => '2027-07-01', 'vence_em' => '2027-07-16', 'atual' => 78000, 'depois' => 90000],
            $this->texto($previa['faturas'][1]),
        );
        $this->assertSame(['mes' => '2028-03-01', 'vence_em' => '2028-03-16', 'atual' => 0, 'depois' => 12000], $this->texto($previa['faturas'][9]));
    }

    public function testCompraExcluidaNaoConta(): void
    {
        $id = $this->comprar(5000, 1, '2027-05-10');
        $this->conexao->update('lancamentos', ['deleted_at' => '2027-05-12 10:00:00'], ['id' => $id]);

        $previa = (new FaturasDoCartao())->previa($this->cartao, new Date('2027-05-14'), 10000, 3);

        $this->assertSame([0, 0, 0], array_column($previa['faturas'], 'atual'));
        $this->assertSame([3334, 3333, 3333], array_column($previa['faturas'], 'depois'));
    }

    public function testCartaoDeOutroPerfilNaoTemPrevia(): void
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'cartao', 'nome' => 'Cartão da empresa']);
        $cartaoVr = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $conta, 'limite_centavos' => 100, 'dia_fechamento' => 1, 'dia_vencimento' => 9]);

        $this->assertNull((new FaturasDoCartao())->previa($cartaoVr, new Date('2027-05-14'), 10000, 1));
    }

    /**
     * @param array<string, mixed> $fatura
     * @return array<string, mixed>
     */
    private function texto(array $fatura): array
    {
        return [
            'mes' => $fatura['mes']->format('Y-m-d'),
            'vence_em' => $fatura['vence_em']->format('Y-m-d'),
            'atual' => $fatura['atual'],
            'depois' => $fatura['depois'],
        ];
    }
}
