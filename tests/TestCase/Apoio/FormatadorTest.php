<?php
declare(strict_types=1);

namespace App\Test\TestCase\Apoio;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Formatação para as telas (HU-07): dinheiro em centavos, sem float, e datas por extenso.
 * Valores fictícios.
 */
class FormatadorTest extends TestCase
{
    public function testMoedaEmReais(): void
    {
        $this->assertSame('R$ 0,00', Formatador::formatarMoeda(0));
        $this->assertSame('R$ 0,05', Formatador::formatarMoeda(5));
        $this->assertSame('R$ 1,00', Formatador::formatarMoeda(100));
        $this->assertSame('R$ 123,45', Formatador::formatarMoeda(12345));
        $this->assertSame('R$ 9.161,00', Formatador::formatarMoeda(916100));
        $this->assertSame('R$ 1.234.567,89', Formatador::formatarMoeda(123456789));
    }

    public function testMoedaNegativa(): void
    {
        $this->assertSame('-R$ 0,01', Formatador::formatarMoeda(-1));
        $this->assertSame('-R$ 1.500,00', Formatador::formatarMoeda(-150000));
    }

    public function testMoedaComSinal(): void
    {
        $this->assertSame('− ' . Formatador::formatarMoeda(100), Formatador::formatarComSinal(-100));
        $this->assertSame(Formatador::formatarMoeda(100), Formatador::formatarComSinal(100));
        $this->assertSame('+ ' . Formatador::formatarMoeda(100), Formatador::formatarComSinal(100, true));
    }

    public function testMoedaNoLimiteDoInteiro(): void
    {
        $this->assertSame('-R$ 92.233.720.368.547.758,08', Formatador::formatarMoeda(PHP_INT_MIN));
    }

    public function testMoedaRecusaFloat(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Formatador::formatarMoeda(10.5);
    }

    public function testDataPorExtenso(): void
    {
        $this->assertSame('12 de maio', Formatador::formatarData(new Date('2027-05-12')));
        $this->assertSame('1 de janeiro', Formatador::formatarData(new Date('2027-01-01')));
        $this->assertSame('31 de dezembro', Formatador::formatarData(new Date('2026-12-31')));
        $this->assertSame('5 de março', Formatador::formatarData(new Date('2027-03-05')));
    }

    public function testDiaComASemana(): void
    {
        $this->assertSame('12 de maio, quarta', Formatador::formatarDia(new Date('2027-05-12')));
        $this->assertSame('9 de maio, domingo', Formatador::formatarDia(new Date('2027-05-09')));
        $this->assertSame('8 de maio, sábado', Formatador::formatarDia(new Date('2027-05-08')));
    }

    public function testMesEAno(): void
    {
        $this->assertSame('Maio de 2027', Formatador::formatarMes(2027, 5));
        $this->assertSame('Março de 2028', Formatador::formatarMes(2028, 3));
    }

    public function testNomeDoMes(): void
    {
        $this->assertSame('maio', Formatador::nomeDoMes(new Date('2027-05-14')));
        $this->assertSame('março', Formatador::nomeDoMes(new Date('2028-03-01')));
    }
}
