<?php
declare(strict_types=1);

namespace App\Test\TestCase\Apoio;

use App\Apoio\Dinheiro;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;

/**
 * Dinheiro em centavos inteiros (HT-07): nunca float. Valores fictícios.
 */
class DinheiroTest extends TestCase
{
    public function testSomaCentavos(): void
    {
        $this->assertSame(0, Dinheiro::somar(8200, -8200));
        $this->assertSame(1, Dinheiro::somar(5001, -5000));
        $this->assertSame(0, Dinheiro::somar());
    }

    public function testRecusaFloatETexto(): void
    {
        foreach ([[82.0, -82.0], ['8200', -8200], [0.1, 0.2]] as $valores) {
            try {
                Dinheiro::somar(...$valores);
                $this->fail('Aceitou valor que não é inteiro: ' . var_export($valores, true));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRecusaEstouro(): void
    {
        $this->expectException(OverflowException::class);

        Dinheiro::somar(PHP_INT_MAX, 1);
    }

    public function testDeTexto(): void
    {
        $this->assertSame(3250, Dinheiro::deTexto('32,50'));
        $this->assertSame(123456, Dinheiro::deTexto('1.234,56'));
        $this->assertSame(700, Dinheiro::deTexto('7'));
        $this->assertSame(50, Dinheiro::deTexto('0,5'));
        $this->assertSame(1200, Dinheiro::deTexto(' 12,00 '));
        $this->assertSame(0, Dinheiro::deTexto('0,00'));
    }

    public function testDeTextoRecusa(): void
    {
        foreach (['', 'abc', '1,234', '12.5', '-3,00', '1.23,00', '1000000000000,00'] as $texto) {
            $this->assertNull(Dinheiro::deTexto($texto), $texto);
        }
    }

    public function testDividirPoeASobraNasPrimeirasPartes(): void
    {
        $this->assertSame([3334, 3333, 3333], Dinheiro::dividir(10000, 3));
        $this->assertSame([12000, 12000], Dinheiro::dividir(24000, 2));
        $this->assertSame([2, 2, 1, 1], Dinheiro::dividir(6, 4));
        $this->assertSame([1, 0, 0], Dinheiro::dividir(1, 3));
        $this->assertSame([500], Dinheiro::dividir(500, 1));
        foreach ([[99999, 7], [1, 12], [123456789, 24]] as [$total, $partes]) {
            $this->assertSame($total, array_sum(Dinheiro::dividir($total, $partes)));
        }
    }

    public function testDividirRecusaPartesInvalidas(): void
    {
        foreach ([[100, 0], [-100, 2]] as [$total, $partes]) {
            try {
                Dinheiro::dividir($total, $partes);
                $this->fail("Aceitou $total em $partes");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
