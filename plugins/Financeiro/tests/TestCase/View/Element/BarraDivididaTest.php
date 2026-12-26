<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use InvalidArgumentException;

/**
 * Barra dividida (Figma: "Barra do corte" em Contas bancárias): as partes de uma conta lado a
 * lado, com o corte inclinado. Largura em atributo do SVG e cor por classe: a política de
 * conteúdo não aceita estilo inline. Valores fictícios.
 */
class BarraDivididaTest extends TestCase
{
    use LerHtmlTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadPlugins(['Financeiro']);
    }

    /**
     * @param list<array{valor: int, cor: string}> $partes
     */
    private function barra(array $partes): string
    {
        return (new AppView())->element('Financeiro.graficos/barra_dividida', ['partes' => $partes]);
    }

    /**
     * Pontos de cada parte: [[x, y], ...] no desenho de 1000 por 28.
     *
     * @return list<list<array{float, float}>>
     */
    private function pontos(string $html): array
    {
        $partes = [];
        foreach ($this->nos($html, '//polygon') as $poligono) {
            $pares = [];
            foreach (explode(' ', $poligono->getAttribute('points')) as $par) {
                [$x, $y] = array_map('floatval', explode(',', $par));
                $pares[] = [$x, $y];
            }
            $partes[] = $pares;
        }

        return $partes;
    }

    public function testTresPartesNaOrdemComAsCores(): void
    {
        $html = $this->barra([
            ['valor' => 171000, 'cor' => 'bradesco'],
            ['valor' => 90000, 'cor' => 'reservas'],
            ['valor' => 30000, 'cor' => 'mae'],
        ]);

        $classes = array_map(fn($no) => $no->getAttribute('class'), $this->nos($html, '//polygon'));
        $this->assertSame([
            'barra-dividida__parte barra-dividida__parte--bradesco',
            'barra-dividida__parte barra-dividida__parte--reservas',
            'barra-dividida__parte barra-dividida__parte--mae',
        ], $classes);
        $this->assertCount(1, $this->nos($html, "//span[contains(@class,'barra-dividida')]/svg[@viewbox='0 0 1000 28'][@preserveaspectratio='none'][@aria-hidden='true']"));
        $this->assertStringNotContainsString('style=', $html);
    }

    /**
     * A primeira começa reta no 0, a última termina reta no 1000, e a largura de cada uma
     * (no meio da altura) segue o valor.
     */
    public function testLarguraProporcional(): void
    {
        $partes = $this->pontos($this->barra([
            ['valor' => 171000, 'cor' => 'bradesco'],
            ['valor' => 90000, 'cor' => 'reservas'],
            ['valor' => 30000, 'cor' => 'mae'],
        ]));

        $this->assertSame([0.0, 0.0], [$partes[0][0][0], $partes[0][3][0]]);
        $this->assertSame([1000.0, 1000.0], [$partes[2][1][0], $partes[2][2][0]]);
        $meio = fn(array $p): float => ($p[1][0] + $p[2][0]) / 2 - ($p[0][0] + $p[3][0]) / 2;
        $total = $meio($partes[0]) + $meio($partes[1]) + $meio($partes[2]);
        $this->assertEqualsWithDelta(171000 / 291000, $meio($partes[0]) / $total, 0.02);
        $this->assertEqualsWithDelta(90000 / 291000, $meio($partes[1]) / $total, 0.02);
        // Entre uma parte e a outra, o corte inclinado (mais à direita em cima) e o respiro.
        $this->assertGreaterThan($partes[0][2][0], $partes[0][1][0]);
        $this->assertGreaterThan($partes[0][2][0], $partes[1][3][0]);
    }

    public function testUmaParteOcupaTudo(): void
    {
        $partes = $this->pontos($this->barra([['valor' => 611600, 'cor' => 'inter']]));

        $this->assertSame([[[0.0, 0.0], [1000.0, 0.0], [1000.0, 28.0], [0.0, 28.0]]], $partes);
    }

    public function testParteZeradaOuNegativaSai(): void
    {
        $html = $this->barra([
            ['valor' => -500, 'cor' => 'principal'],
            ['valor' => 0, 'cor' => 'reservas'],
            ['valor' => 300, 'cor' => 'mae'],
        ]);

        $this->assertSame(['barra-dividida__parte barra-dividida__parte--mae'], array_map(fn($no) => $no->getAttribute('class'), $this->nos($html, '//polygon')));
    }

    public function testSemValorFicaVazia(): void
    {
        $html = $this->barra([['valor' => 0, 'cor' => 'inter']]);

        $this->assertSame(['barra-dividida__parte barra-dividida__parte--vazia'], array_map(fn($no) => $no->getAttribute('class'), $this->nos($html, '//polygon')));
    }

    public function testPartePrevistaFicaMaisClara(): void
    {
        $html = $this->barra([['valor' => 100, 'cor' => 'inter'], ['valor' => 50, 'cor' => 'inter', 'previsto' => true]]);

        $this->assertSame(
            ['barra-dividida__parte barra-dividida__parte--inter', 'barra-dividida__parte barra-dividida__parte--inter barra-dividida__parte--previsto'],
            array_map(fn($no) => $no->getAttribute('class'), $this->nos($html, '//polygon')),
        );
    }

    /**
     * A legenda tem que ter toda cor que a barra aceita, com a mesma variável.
     */
    public function testAChaveTemAMesmaCorDaParte(): void
    {
        $css = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'componentes.css');

        preg_match_all('/\.barra-dividida__parte--([a-z]+),\s*\.chave--([a-z]+)\s*\{\s*fill: (var\([a-z-]+\));\s*background: (var\([a-z-]+\));/', $css, $regras, PREG_SET_ORDER);

        $this->assertCount(16, $regras);
        foreach ($regras as [, $parte, $chave, $fill, $fundo]) {
            $this->assertSame([$parte, $fill], [$chave, $fundo]);
            $this->assertStringContainsString("barra-dividida__parte--$parte", $this->barra([['valor' => 1, 'cor' => $parte]]));
        }
    }

    public function testCorDesconhecidaERecusada(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->barra([['valor' => 1, 'cor' => 'red;fill:url(x)']]);
    }

    public function testCoresPorVariavel(): void
    {
        $css = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'componentes.css');

        foreach ([
            'inter' => '--cor-cartao-inter',
            'bradesco' => '--cor-cartao-bradesco',
            'principal' => '--cor-principal',
            'investimento' => '--cor-serie-amarelo',
            'reservas' => '--cor-corte-reservas',
            'mae' => '--cor-corte-mae',
            'vazia' => '--cor-borda',
        ] as $cor => $variavel) {
            $this->assertMatchesRegularExpression(
                '/\.barra-dividida__parte--' . $cor . ',[^{]*\{\s*fill:\s*var\(' . $variavel . '\);/',
                $css,
                $cor,
            );
        }
        $this->assertMatchesRegularExpression('/\.barra-dividida\s*\{[^}]*height:\s*28px;[^}]*border-radius:\s*10px;[^}]*overflow:\s*hidden;/', $css);
    }
}
