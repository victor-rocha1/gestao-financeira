<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Enum;

use Cake\TestSuite\TestCase;
use Collator;
use Financeiro\Enum\ResgateInvestimento;
use Financeiro\Enum\TipoInvestimento;

/**
 * Os selects do investimento (HU-21): todo caso tem nome e a lista vem em ordem alfabética,
 * com Outro por último.
 */
class TipoInvestimentoTest extends TestCase
{
    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function listas(): array
    {
        return [
            'tipo' => [TipoInvestimento::opcoes()],
            'resgate' => [ResgateInvestimento::opcoes()],
        ];
    }

    /**
     * @param array<string, string> $opcoes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('listas')]
    public function testOrdemAlfabeticaComOutroNoFim(array $opcoes): void
    {
        $nomes = array_values($opcoes);
        $ultimo = array_pop($nomes);
        $ordenados = $nomes;
        (new Collator('pt_BR'))->sort($ordenados);

        $this->assertStringStartsWith('Outro', $ultimo);
        $this->assertSame($ordenados, $nomes);
    }

    public function testValoresNoPadraoDoBanco(): void
    {
        foreach (TipoInvestimento::cases() as $tipo) {
            $this->assertMatchesRegularExpression('/^[a-z]+(_[a-z]+)*$/', $tipo->value);
            $this->assertLessThanOrEqual(30, strlen($tipo->value));
        }
    }
}
