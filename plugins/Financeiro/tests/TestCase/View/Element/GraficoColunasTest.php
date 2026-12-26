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

    private function grafico(int $investido = 0): string
    {
        return (new AppView())->element('Financeiro.graficos/grafico_colunas', [
            'meses' => [
                ['rotulo' => 'jan', 'receitas' => 100000, 'despesas' => 60000, 'investido' => $investido, 'sobra' => 40000 - $investido],
                ['rotulo' => 'fev', 'receitas' => 0, 'despesas' => 125000, 'investido' => 0, 'sobra' => -125000],
            ],
            'descricao' => 'Receitas e despesas de 2027',
        ]);
    }

    public function testDuasColunasPorMesNaEscalaDaMaior(): void
    {
        $html = $this->grafico();

        $this->assertSame(['jan', 'fev'], $this->textos($html, "//*[contains(@class,'colunas__nome')]"));
        $this->assertSame(['80%', '0%'], array_map(fn($no): string => $no->getAttribute('height'), $this->nos($html, "//*[name()='rect'][contains(@class,'colunas__valor--receita')]")));
        $this->assertSame(['48%', '100%'], array_map(fn($no): string => $no->getAttribute('height'), $this->nos($html, "//*[name()='rect'][contains(@class,'colunas__valor--despesa')]")));
        $this->assertStringNotContainsString('style=', $html);
    }

    public function testValorEmCimaDeCadaColuna(): void
    {
        $this->assertSame(['1.000', '600', '0', '1.250'], $this->textos($this->grafico(), "//*[contains(@class,'colunas__numero')]"));
    }

    public function testInvestidoSoApareceQuandoHouve(): void
    {
        $this->assertSame(['Receitas', 'Despesas'], $this->textos($this->grafico(), "//*[@class='legenda']/li"));
        $this->assertCount(0, $this->nos($this->grafico(), "//*[contains(@class,'colunas__valor--investido')]"));

        $html = $this->grafico(20000);
        $this->assertSame(['Receitas', 'Despesas', 'Investido'], $this->textos($html, "//*[@class='legenda']/li"));
        $this->assertSame(['16%', '0%'], array_map(fn($no): string => $no->getAttribute('height'), $this->nos($html, "//*[contains(@class,'colunas__valor--investido')]")));
    }

    public function testTabelaDizQuantoSobrouEmCadaMes(): void
    {
        $html = $this->grafico(20000);

        $this->assertSame(['Mês', 'Receitas', 'Despesas', 'Investido', 'Sobrou'], $this->textos($html, '//thead//th'));
        $this->assertSame(['jan', 'fev'], $this->textos($html, '//tbody//th'));
        $this->assertSame(['R$ 1.000,00', 'R$ 600,00', 'R$ 200,00', 'R$ 200,00', 'R$ 0,00', 'R$ 1.250,00', 'R$ 0,00', '− R$ 1.250,00'], $this->textos($html, '//tbody//td'));
    }

    public function testLeitorDeTelaRecebeOsValores(): void
    {
        $figura = $this->nos($this->grafico(), "//figure[@role='img']");

        $this->assertCount(1, $figura);
        $this->assertStringContainsString('Receitas e despesas de 2027: jan, receitas R$', str_replace("\u{a0}", ' ', $figura[0]->getAttribute('aria-label')));
    }
}
