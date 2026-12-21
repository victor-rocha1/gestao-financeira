<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Enum;

use Cake\TestSuite\TestCase;
use Financeiro\Enum\FaixaDoOrcamento;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Faixas do orçamento (HU-28): até 70% tranquilo, de 70% a 90% atenção, acima de 90% crítico.
 */
class FaixaDoOrcamentoTest extends TestCase
{
    /**
     * @return array<string, array{int, \Financeiro\Enum\FaixaDoOrcamento}>
     */
    public static function porcentagens(): array
    {
        return [
            'zero' => [0, FaixaDoOrcamento::Tranquilo],
            '70' => [70, FaixaDoOrcamento::Tranquilo],
            '71' => [71, FaixaDoOrcamento::Atencao],
            '90' => [90, FaixaDoOrcamento::Atencao],
            '91' => [91, FaixaDoOrcamento::Critico],
            'passou' => [140, FaixaDoOrcamento::Critico],
        ];
    }

    #[DataProvider('porcentagens')]
    public function testFaixaPelaPorcentagem(int $porcentagem, FaixaDoOrcamento $faixa): void
    {
        $this->assertSame($faixa, FaixaDoOrcamento::daPorcentagem($porcentagem));
    }

    public function testRotulos(): void
    {
        $this->assertSame(['Tranquilo', 'Atenção', 'Crítico'], array_map(fn(FaixaDoOrcamento $faixa): string => $faixa->rotulo(), FaixaDoOrcamento::cases()));
    }
}
