<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Service\ListaDeParceladas;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Compras parceladas (HU-19): quanto falta, quanto cai na fatura do mês, cada compra com a
 * parcela, o progresso e o fim, e quanto as parcelas somam nos meses que vêm. Hoje é 14 de
 * maio de 2027; o cartão fecha dia 8. Dados fictícios.
 */
class ListaDeParceladasTest extends TestCase
{
    use DadosDoPerfilTrait;

    private int $cartao;

    private int $envio = 50;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo', 'banco' => 'inter']);
        $this->cartao = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'limite_centavos' => 900000, 'dia_fechamento' => 8, 'dia_vencimento' => 16]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function comprar(int $centavos, int $parcelas, string $data, ?string $descricao): int
    {
        return (new LancarCompraNoCartao(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => $parcelas,
            'data' => new Date($data),
            'descricao' => $descricao,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    public function testFaltaOMesAsComprasEOsMesesQueVem(): void
    {
        $geladeira = $this->comprar(60000, 6, '2027-01-20', 'Geladeira');
        $passagens = $this->comprar(30000, 3, '2027-05-10', null);
        $this->comprar(5000, 1, '2027-05-05', 'À vista');
        $this->comprar(4000, 2, '2027-01-05', 'Já terminou');
        $excluida = $this->comprar(9000, 3, '2027-05-01', 'Excluída');
        $this->conexao->update('lancamentos', ['deleted_at' => '2027-05-02 10:00:00'], ['id' => $excluida]);

        $parceladas = (new ListaDeParceladas())->resumo(new Date('2027-05-14'));

        $this->assertSame(30000 + 30000, $parceladas['falta']);
        $this->assertSame(10000, $parceladas['noMes']);
        $this->assertSame(
            [
                [$geladeira, 'Geladeira', 'Cartão de exemplo', 10000, 3, 6, 30000, '2027-07-01', 'inter'],
                [$passagens, 'Categoria refeicao', 'Cartão de exemplo', 10000, 0, 3, 30000, '2027-08-01', 'inter'],
            ],
            array_map(fn(array $compra): array => [
                $compra['id'], $compra['titulo'], $compra['cartao'], $compra['parcela'], $compra['pagas'],
                $compra['parcelas'], $compra['falta'], $compra['ate']->format('Y-m-d'), $compra['cor_do_cartao'],
            ], $parceladas['compras']),
        );
        $this->assertSame(['2027-06-01' => 20000, '2027-07-01' => 20000, '2027-08-01' => 10000], $parceladas['meses']);
        $this->assertSame('2027-09-01', $parceladas['livreEm']->format('Y-m-d'));
    }

    public function testCompraDaAberturaContaAsParcelasJaPagasAntesDe2027(): void
    {
        // Geladeira de 12 parcelas, comprada em 2026, com 10 faltando em 31/12 (HU-32).
        $aberturas = new \Financeiro\Action\GravarAbertura(new GravarLancamento(new Date('2027-01-15')));
        $aberturas->parcelada([
            'chave_envio' => self::chave(99),
            'cartao_id' => $this->cartao,
            'descricao' => 'Geladeira',
            'categoria_id' => $this->ids['categoria_refeicao'],
            'data' => new Date('2026-10-25'),
            'valor_parcela' => 24000,
            'total' => 12,
            'faltam' => 10,
        ]);

        $compra = (new ListaDeParceladas())->resumo(new Date('2027-01-15'))['compras'][0];

        $this->assertSame(2, $compra['pagas']);
        $this->assertSame(12, $compra['parcelas']);
        $this->assertSame(240000, $compra['falta']);
    }

    public function testSemParceladas(): void
    {
        $this->comprar(5000, 1, '2027-05-05', null);

        $parceladas = (new ListaDeParceladas())->resumo(new Date('2027-05-14'));

        $this->assertSame([0, 0, [], [], null], [$parceladas['falta'], $parceladas['noMes'], $parceladas['compras'], $parceladas['meses'], $parceladas['livreEm']]);
    }
}
