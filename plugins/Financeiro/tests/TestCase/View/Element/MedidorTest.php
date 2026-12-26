<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use InvalidArgumentException;

/**
 * Medidor (HU-28; Figma: Orçamento e Relatórios): a trilha e o valor proporcional ao total.
 */
class MedidorTest extends TestCase
{
    use LerHtmlTrait;

    private function medidor(int $valor, int $total, string $cor = 'tranquilo', string $tamanho = 'normal'): string
    {
        return (new AppView())->element('Financeiro.graficos/medidor', ['valor' => $valor, 'total' => $total, 'cor' => $cor, 'tamanho' => $tamanho]);
    }

    public function testValorProporcionalAoTotal(): void
    {
        $html = $this->medidor(18000, 19000, 'critico');

        $valor = $this->nos($html, "//*[name()='rect'][contains(@class,'medidor__valor--critico')]");
        $this->assertCount(1, $valor);
        $this->assertSame('94.73%', $valor[0]->getAttribute('width'));
        $this->assertCount(1, $this->nos($html, "//*[name()='svg'][@aria-hidden='true']"));
        $this->assertStringNotContainsString('style=', $html);
    }

    public function testPassouFicaCheioEZeroSemValor(): void
    {
        $this->assertSame('100%', $this->nos($this->medidor(30000, 19000), "//*[contains(@class,'medidor__valor')]")[0]->getAttribute('width'));
        $this->assertCount(0, $this->nos($this->medidor(0, 19000), "//*[contains(@class,'medidor__valor')]"));
        $this->assertCount(0, $this->nos($this->medidor(10, 0), "//*[contains(@class,'medidor__valor')]"));
    }

    public function testCorDeCategoriaETamanhoGrande(): void
    {
        $html = $this->medidor(100, 200, 'petroleo', 'grande');

        $this->assertCount(1, $this->nos($html, "//*[contains(@class,'medidor--grande')]"));
        $this->assertCount(1, $this->nos($html, "//*[contains(@class,'medidor__valor--petroleo')]"));
    }

    public function testCorDesconhecidaRecusa(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->medidor(1, 2, '#ff0000');
    }

    public function testOQueAindaVaiCairApareceMaisClaro(): void
    {
        $html = (new AppView())->element('Financeiro.graficos/medidor', ['valor' => 5000, 'previsto' => 2500, 'total' => 10000, 'cor' => 'tranquilo', 'tamanho' => 'normal']);

        $this->assertSame('75%', $this->nos($html, "//*[contains(@class,'medidor__previsto')]")[0]->getAttribute('width'));
        $this->assertCount(0, $this->nos($this->medidor(5000, 10000), "//*[contains(@class,'medidor__previsto')]"));
    }
}
