<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Cartão de seção (Figma: os blocos de Configurações): um painel com o título do bloco.
 */
class SecaoTest extends TestCase
{
    use LerHtmlTrait;

    /**
     * @param array<string, mixed> $dados
     */
    private function secao(array $dados = []): string
    {
        return (new AppView())->element('secao', $dados + ['id' => 'seguranca', 'titulo' => 'Segurança', 'conteudo' => '<p>corpo</p>']);
    }

    /**
     * @return array<string, string>
     */
    private function regra(string $seletor, string $css): array
    {
        $this->assertSame(1, preg_match('/(?:^|\}|\*\/)\s*' . preg_quote($seletor, '/') . '\s*(?:,[^{}]*)?\{([^}]*)\}/', $css, $achado), "Falta a regra $seletor");
        preg_match_all('/([a-z-]+)\s*:\s*([^;]+);/', $achado[1], $partes, PREG_SET_ORDER);

        return array_column(array_map(fn(array $p): array => [$p[1], trim($p[2])], $partes), 1, 0);
    }

    public function testSecaoComTitulo(): void
    {
        $html = $this->secao();

        $this->assertCount(1, $this->nos($html, "//section[contains(@class,'secao')][@aria-labelledby='seguranca-titulo']"));
        $this->assertSame(['Segurança'], $this->textos($html, "//h2[@id='seguranca-titulo']"));
        // O espaço de 14 fica entre o título e o corpo; as linhas do corpo ficam coladas (Figma).
        $this->assertCount(1, $this->nos($html, "//section/div[contains(@class,'secao__corpo')]/p[.='corpo']"));
    }

    public function testEscapaOTitulo(): void
    {
        $html = $this->secao(['titulo' => '<b>Dados</b>']);

        $this->assertStringContainsString('&lt;b&gt;Dados&lt;/b&gt;', $html);
    }

    /**
     * Complemento à direita do título (Figma: "Ver entradas e retiradas" na Conta Bradesco).
     */
    public function testComplementoAoLadoDoTitulo(): void
    {
        $html = $this->secao(['complemento' => '<a href="/x">Editar</a>']);

        $this->assertCount(1, $this->nos($html, "//section/div[contains(@class,'secao__cabecalho')]/h2[@id='seguranca-titulo']"));
        $this->assertSame(['Editar'], $this->textos($html, "//div[contains(@class,'secao__cabecalho')]/a[@href='/x']"));
        // Sem complemento, o título continua direto no bloco.
        $this->assertCount(1, $this->nos($this->secao(), "//section/h2"));
    }

    /**
     * Texto embaixo do título (Figma: "Usadas em Movimentar conta, Entrada." em Categorias).
     */
    public function testDescricaoEmbaixoDoTitulo(): void
    {
        $html = $this->secao(['descricao' => 'Usadas em <b>Entrada</b>.']);

        $this->assertSame(['Usadas em <b>Entrada</b>.'], $this->textos($html, "//section/div[contains(@class,'secao__cabecalho')]/div/p[contains(@class,'secao__descricao')]"));
        $this->assertCount(1, $this->nos($html, "//div[contains(@class,'secao__cabecalho')]/div/h2[@id='seguranca-titulo']"));
        $this->assertCount(0, $this->nos($this->secao(), "//p[contains(@class,'secao__descricao')]"));
    }

    public function testMedidasDoFigma(): void
    {
        $css = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'componentes.css');
        $secao = $this->regra('.secao', $css);

        $this->assertSame(['var(--cor-painel)', '16px', '22px', '14px'], [$secao['background'], $secao['border-radius'], $secao['padding'], $secao['gap']]);
        $this->assertSame(['flex', 'column'], array_values(array_intersect_key($this->regra('.secao__corpo', $css), ['display' => 1, 'flex-direction' => 1])));
        $this->assertArrayNotHasKey('gap', $this->regra('.secao__corpo', $css));
        $titulo = $this->regra('.secao__titulo', $css);
        $this->assertSame(['600 18px/24px var(--font-sans)', '36px'], [$titulo['font'], $titulo['min-height']]);
        // No celular, o bloco vai de ponta a ponta, sem cantos (Figma: Ce-configurac-o-es).
        $this->assertMatchesRegularExpression('/@media \(max-width: 767\.98px\)\s*\{[^@]*\.secao\s*\{[^}]*border-radius:\s*0;[^}]*padding:\s*16px 16px 18px;/', $css);
    }
}
