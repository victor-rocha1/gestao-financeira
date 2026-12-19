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
}
