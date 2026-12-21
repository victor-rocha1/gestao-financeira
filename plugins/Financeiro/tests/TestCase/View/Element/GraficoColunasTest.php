<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Gráfico de colunas (HU-29; Figma: "Gráfico de colunas" em Relatórios): receitas e despesas
 * lado a lado em cada mês, a maior coluna com a altura toda.
 */
class GraficoColunasTest extends TestCase
{
    use LerHtmlTrait;

    private function grafico(): string
    {
        return (new AppView())->element('Financeiro.grafico_colunas', [
            'meses' => [
                ['rotulo' => 'jan', 'receitas' => 100000, 'despesas' => 60000],
                ['rotulo' => 'fev', 'receitas' => 0, 'despesas' => 125000],
            ],
            'descricao' => 'Receitas e despesas de 2027',
        ]);
    }

    public function testDuasColunasPorMesNaEscalaDaMaior(): void
    {
        $html = $this->grafico();

        $this->assertSame(['jan', 'fev'], $this->textos($html, "//*[contains(@class,'colunas__nome')]"));
        $this->assertSame(['80', '0'], array_map(fn($no): string => $no->getAttribute('height'), $this->nos($html, "//*[name()='rect'][contains(@class,'colunas__valor--receita')]")));
        $this->assertSame(['48', '100'], array_map(fn($no): string => $no->getAttribute('height'), $this->nos($html, "//*[name()='rect'][contains(@class,'colunas__valor--despesa')]")));
        $this->assertStringNotContainsString('style=', $html);
    }

    public function testLeitorDeTelaRecebeOsValores(): void
    {
        $figura = $this->nos($this->grafico(), "//figure[@role='img']");

        $this->assertCount(1, $figura);
        $this->assertStringContainsString('Receitas e despesas de 2027: jan, receitas R$', str_replace("\u{a0}", ' ', $figura[0]->getAttribute('aria-label')));
    }
}
