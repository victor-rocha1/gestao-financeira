<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Model\Entity;

use Financeiro\Model\Entity\Investimento;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Quanto de uma mudança no saldo da aplicação é da outra pessoa (HU-25). Dados fictícios.
 */
class InvestimentoTest extends TestCase
{
    /**
     * @return array<string, array{int, int, int, int, int}> Porcentagem, variação, saldo antes, dela antes, dela na variação.
     */
    public static function variacoes(): array
    {
        return [
            'primeira aplicação' => [20, 50000, 0, 0, 10000],
            'rendimento' => [20, 5000, 100000, 20000, 1000],
            'queda' => [20, -5000, 100000, 20000, -1000],
            'resgate de parte' => [20, -30000, 50000, 10000, -6000],
            'resgate de tudo zera a parte' => [33, -101, 101, 33, -33],
            // 101 a 33% dá 33,33: ela já tem 33 e o centavo novo é do usuário.
            'centavo não acumula' => [33, 1, 100, 33, 0],
            // Ela tinha um centavo a menos do que devia: a próxima mudança acerta.
            'acerta o centavo que faltava' => [20, 5000, 100000, 19999, 1001],
            // A parte dela nunca passa da mudança nem anda para o lado contrário.
            'não passa da variação' => [50, 1, 100, 40, 1],
            'não anda ao contrário' => [50, 2, 100, 60, 0],
            'queda não anda ao contrário' => [50, -2, 100, 40, 0],
        ];
    }

    #[DataProvider('variacoes')]
    public function testParteDaPessoa(int $porcentagem, int $variacao, int $saldo, int $dela, int $esperado): void
    {
        $investimento = new Investimento(['pessoa_conta_id' => 9, 'parte_pessoa' => $porcentagem]);

        $this->assertSame($esperado, $investimento->parteDaPessoa($variacao, $saldo, $dela));
    }

    public function testSemPessoaNadaEDela(): void
    {
        $this->assertSame(0, (new Investimento())->parteDaPessoa(5000, 100000, 0));
    }
}
