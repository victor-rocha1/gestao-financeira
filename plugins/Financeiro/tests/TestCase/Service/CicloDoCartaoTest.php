<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Service\CicloDoCartao;
use InvalidArgumentException;

/**
 * Ciclo do cartão (Arquitetura, Cartões): em que fatura cai cada compra e quando cada fatura
 * fecha e vence. A fatura leva o nome do mês em que vence.
 */
class CicloDoCartaoTest extends TestCase
{
    private function mes(CicloDoCartao $ciclo, string $compra): string
    {
        return $ciclo->faturaDaCompra(new Date($compra))->format('Y-m-d');
    }

    public function testCompraAntesDoFechamentoFicaNaFaturaDoMes(): void
    {
        $ciclo = new CicloDoCartao(8, 16);

        $this->assertSame('2027-05-01', $this->mes($ciclo, '2027-04-12'));
        $this->assertSame('2027-05-01', $this->mes($ciclo, '2027-05-07'));
    }

    public function testCompraNoDiaDoFechamentoOuDepoisVaiParaASeguinte(): void
    {
        $ciclo = new CicloDoCartao(8, 16);

        $this->assertSame('2027-06-01', $this->mes($ciclo, '2027-05-08'));
        $this->assertSame('2027-06-01', $this->mes($ciclo, '2027-05-14'));
        $this->assertSame('2028-01-01', $this->mes($ciclo, '2027-12-31'));
    }

    public function testFechamentoDepoisDoVencimentoFechaNoMesAnterior(): void
    {
        // Fecha dia 28, vence dia 5: a fatura de junho fecha em 28 de maio e vence em 5 de junho.
        $ciclo = new CicloDoCartao(28, 5);

        $this->assertSame('2027-05-28', $ciclo->fechamento(new Date('2027-06-01'))->format('Y-m-d'));
        $this->assertSame('2027-06-05', $ciclo->vencimento(new Date('2027-06-01'))->format('Y-m-d'));
        $this->assertSame('2027-06-01', $this->mes($ciclo, '2027-05-27'));
        $this->assertSame('2027-07-01', $this->mes($ciclo, '2027-05-28'));
        $this->assertSame('2027-07-01', $this->mes($ciclo, '2027-06-02'));
    }

    public function testDia31UsaOUltimoDiaDoMes(): void
    {
        $ciclo = new CicloDoCartao(31, 10);

        $this->assertSame('2027-02-28', $ciclo->fechamento(new Date('2027-03-01'))->format('Y-m-d'));
        $this->assertSame('2028-02-29', $ciclo->fechamento(new Date('2028-03-01'))->format('Y-m-d'));
        $this->assertSame('2027-04-30', $ciclo->fechamento(new Date('2027-05-01'))->format('Y-m-d'));
        $this->assertSame('2027-03-01', $this->mes($ciclo, '2027-02-27'));
        $this->assertSame('2027-04-01', $this->mes($ciclo, '2027-02-28'));

        $vence31 = new CicloDoCartao(20, 31);
        $this->assertSame('2027-02-28', $vence31->vencimento(new Date('2027-02-01'))->format('Y-m-d'));
        $this->assertSame('2027-02-20', $vence31->fechamento(new Date('2027-02-01'))->format('Y-m-d'));
    }

    public function testMesmoDiaDeFechamentoEVencimentoFechaNoMesAnterior(): void
    {
        $ciclo = new CicloDoCartao(10, 10);

        $this->assertSame('2027-05-10', $ciclo->fechamento(new Date('2027-06-01'))->format('Y-m-d'));
        $this->assertSame('2027-06-10', $ciclo->vencimento(new Date('2027-06-01'))->format('Y-m-d'));
    }

    public function testParcelasVaoUmaPorFatura(): void
    {
        $ciclo = new CicloDoCartao(8, 16);

        $faturas = array_map(fn(Date $mes): string => $mes->format('Y-m'), $ciclo->faturasDasParcelas(new Date('2027-11-20'), 3));

        $this->assertSame(['2027-12', '2028-01', '2028-02'], $faturas);
    }

    public function testDiasForaDe1A31SaoRecusados(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CicloDoCartao(0, 32);
    }
}
