<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Enum;

use Financeiro\Enum\Banco;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O banco dito no nome da conta ou do cartão e a cor de quem não tem banco conhecido.
 */
class BancoTest extends TestCase
{
    #[DataProvider('nomes')]
    public function testDoNome(string $nome, ?Banco $banco): void
    {
        $this->assertSame($banco, Banco::doNome($nome));
    }

    /**
     * @return array<string, array{string, \Financeiro\Enum\Banco|null}>
     */
    public static function nomes(): array
    {
        return [
            'no fim' => ['Cartão do Inter', Banco::Inter],
            'maiúsculas' => ['BRADESCO', Banco::Bradesco],
            'outra palavra' => ['Cartão Internacional', null],
            'dois bancos' => ['CDB Bradesco no Inter', null],
            'nenhum' => ['Cartão de exemplo', null],
        ];
    }

    public function testBancoDesconhecidoFicaNeutro(): void
    {
        $this->assertSame('neutro', Banco::cor(null));
        $this->assertSame('neutro', Banco::cor('outro'));
        $this->assertSame('inter', Banco::cor('inter'));
    }
}
