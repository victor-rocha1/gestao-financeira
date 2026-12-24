<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Financeiro\Enum\CorCategoria;
use Financeiro\Service\CoresDaBarra;
use PHPUnit\Framework\TestCase;

/**
 * Cada parte da barra do Início com a sua cor, sem repetir.
 */
class CoresDaBarraTest extends TestCase
{
    /**
     * @param list<string> $cores
     * @return list<string>
     */
    private function cores(array $cores): array
    {
        return array_column(CoresDaBarra::semRepetir(array_map(fn(string $cor): array => ['cor' => $cor], $cores)), 'cor');
    }

    public function testAPrimeiraFicaComACorDelaEARepetidaPegaUmaLivre(): void
    {
        $this->assertSame(['rosa', 'verde', 'azul'], $this->cores(['rosa', 'rosa', 'azul']));
    }

    public function testCorIgualComOutroNomeTambemConta(): void
    {
        // O azul do disponível, o laranja do Inter e o verde das contas são os das categorias.
        $cores = $this->cores(['principal', 'inter', 'pendentes', 'azul', 'laranja', 'verde', 'roxo']);

        $this->assertSame(['principal', 'inter', 'pendentes', 'rosa', 'amarelo', 'marrom', 'roxo'], $cores);
    }

    public function testMuitasPartesSemRepetir(): void
    {
        $cores = $this->cores(['principal', 'inter', 'pendentes', ...array_column(CorCategoria::cases(), 'value'), 'rosa']);

        $this->assertSame($cores, array_unique($cores));
    }

    public function testQuandoAcabamAsCoresFicaADela(): void
    {
        $this->assertCount(30, $this->cores(array_fill(0, 30, 'azul')));
    }
}
