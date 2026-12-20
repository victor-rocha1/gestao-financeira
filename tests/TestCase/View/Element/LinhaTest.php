<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use InvalidArgumentException;

/**
 * Linha com ícone e seta (Figma: Configurações e Menu do celular). É um link, um botão ou
 * só texto. Ícone e seta são decorativos: quem lê a tela ouve o título e a descrição.
 */
class LinhaTest extends TestCase
{
    use LerHtmlTrait;

    /**
     * @param array<string, mixed> $dados
     */
    private function linha(array $dados = []): string
    {
        return (new AppView())->element('linha', $dados + ['titulo' => 'Sair', 'icone' => 'sign-out']);
    }

    /**
     * Declarações de uma regra (seletor exato) do componentes.css.
     *
     * @return array<string, string>
     */
    private function regra(string $seletor): array
    {
        $css = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'componentes.css');
        $this->assertSame(1, preg_match('/(?:^|\}|\*\/)\s*' . preg_quote($seletor, '/') . '\s*\{([^}]*)\}/', $css, $achado), "Falta a regra $seletor");
        preg_match_all('/([a-z-]+)\s*:\s*([^;]+);/', $achado[1], $partes, PREG_SET_ORDER);

        return array_column(array_map(fn(array $p): array => [$p[1], trim($p[2])], $partes), 1, 0);
    }

    public function testLinhaComoLink(): void
    {
        $html = $this->linha(['url' => '/teste/a', 'descricao' => 'Só neste aparelho']);
        $link = $this->nos($html, "//a[contains(@class,'linha')][@href='/teste/a']");

        $this->assertCount(1, $link);
        $this->assertSame(['Sair'], $this->textos($html, "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Só neste aparelho'], $this->textos($html, "//*[contains(@class,'linha__descricao')]"));
        $this->assertCount(1, $this->nos($html, "//a//i[contains(@class,'ph-caret-right')]"));
        $this->assertCount(1, $this->nos($html, "//a/span[contains(@class,'linha__icone')]//i[contains(@class,'ph-sign-out')]"));
    }

    public function testLinhaComoBotao(): void
    {
        $html = $this->linha(['tipo' => 'button', 'atributos' => ['x-data' => 'modal', 'data-modal' => 'confirmar', 'x-on:click' => 'abrir', 'class' => 'troca']]);
        $botao = $this->nos($html, "//button[@type='button']");

        $this->assertCount(1, $botao);
        $this->assertSame('linha', $botao[0]->getAttribute('class'));
        $this->assertSame('confirmar', $botao[0]->getAttribute('data-modal'));
        $this->assertSame('abrir', $botao[0]->getAttribute('x-on:click'));
        $this->assertCount(1, $this->nos($html, "//button//i[contains(@class,'ph-caret-right')]"));
        $this->assertCount(1, $this->nos($this->linha(['tipo' => 'submit']), "//button[@type='submit']"));
    }

    public function testLinhaSoTextoSemSeta(): void
    {
        $html = $this->linha(['titulo' => 'Conta Google', 'icone' => 'lock', 'descricao' => 'Só a sua conta pode entrar']);

        $this->assertCount(1, $this->nos($html, "//div[contains(@class,'linha')]"));
        $this->assertCount(0, $this->nos($html, '//a|//button'));
        $this->assertCount(0, $this->nos($html, "//i[contains(@class,'ph-caret-right')]"));
    }

    public function testSemDescricaoNaoTemOCampo(): void
    {
        $this->assertCount(0, $this->nos($this->linha(['url' => '/x']), "//*[contains(@class,'linha__descricao')]"));
    }

    public function testCorDaBolinhaDoIcone(): void
    {
        $this->assertCount(1, $this->nos($this->linha(), "//span[contains(@class,'linha__icone--principal')]"));
        $this->assertCount(1, $this->nos($this->linha(['cor' => 'petroleo']), "//span[contains(@class,'linha__icone--petroleo')]"));
        $this->assertCount(1, $this->nos($this->linha(['cor' => 'sucesso']), "//span[contains(@class,'linha__icone--sucesso')]"));
    }

    public function testCorOuTipoDesconhecidoFalha(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->linha(['cor' => 'rosa-choque']);
    }

    public function testTipoDesconhecidoFalha(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->linha(['tipo' => 'reset']);
    }

    public function testIconesDecorativos(): void
    {
        $html = $this->linha(['url' => '/x']);

        $this->assertCount(2, $this->nos($html, "//i[@aria-hidden='true']"));
    }

    public function testEscapaOsTextos(): void
    {
        $html = $this->linha(['titulo' => '<b>Sair</b>', 'descricao' => '<i>já</i>', 'url' => '/x']);

        $this->assertStringContainsString('&lt;b&gt;Sair&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;i&gt;já&lt;/i&gt;', $html);
    }

    /**
     * Reservas e "Com a sua mãe" (Figma: Contas bancárias): o valor fica à direita, no lugar da seta.
     */
    public function testValorADireitaNoLugarDaSeta(): void
    {
        $html = $this->linha(['titulo' => 'Seguro do carro', 'icone' => 'car', 'cor' => 'roxo', 'valor' => 'R$ 900,00']);

        $this->assertSame(['R$ 900,00'], $this->textos($html, "//div[contains(@class,'linha')]/span[contains(@class,'linha__valor')]"));
        $this->assertCount(1, $this->nos($html, "//span[contains(@class,'linha__icone--roxo')]"));
        $this->assertCount(0, $this->nos($html, "//i[contains(@class,'ph-caret-right')]"));
        $this->assertCount(1, $this->nos($this->linha(['url' => '/x', 'valor' => 'R$ 1,00']), "//a/span[contains(@class,'linha__valor')]"));
        $this->assertCount(0, $this->nos($this->linha(['url' => '/x', 'valor' => 'R$ 1,00']), "//i[contains(@class,'ph-caret-right')]"));
        $this->assertStringContainsString('&lt;b&gt;', $this->linha(['valor' => '<b>1</b>']));
        $this->assertSame('600 16px/24px var(--font-sans)', $this->regra('.linha__valor')['font']);
        $roxo = $this->regra('.linha__icone--roxo');
        $this->assertSame(['var(--cor-categoria-roxo-suave)', 'var(--cor-categoria-roxo)'], [$roxo['background'], $roxo['color']]);
    }

    /**
     * Entradas em Categorias (Figma): só o texto, sem ícone.
     */
    public function testLinhaSemIcone(): void
    {
        $html = $this->linha(['titulo' => 'Salário', 'icone' => null, 'url' => '/x']);

        $this->assertCount(0, $this->nos($html, "//span[contains(@class,'linha__icone')]"));
        $this->assertSame(['Salário'], $this->textos($html, "//*[contains(@class,'linha__titulo')]"));
    }

    /**
     * As 7 cores de categoria (HU-08): a mesma bolinha em toda tela.
     */
    public function testCoresDeCategoria(): void
    {
        foreach (['azul', 'verde', 'roxo', 'rosa', 'laranja', 'petroleo', 'cinza'] as $cor) {
            $this->assertCount(1, $this->nos($this->linha(['cor' => $cor]), "//span[contains(@class,'linha__icone--$cor')]"), $cor);
            $regra = $this->regra(".linha__icone--$cor");
            $this->assertSame(["var(--cor-categoria-$cor-suave)", "var(--cor-categoria-$cor)"], [$regra['background'], $regra['color']], $cor);
        }
    }

    public function testMedidasDoFigma(): void
    {
        $linha = $this->regra('.linha');
        $this->assertSame(['10px 0', '12px', '44px'], [$linha['padding'], $linha['gap'], $linha['min-height']]);
        $icone = $this->regra('.linha__icone');
        $this->assertSame(['40px', '40px', '20px'], [$icone['width'], $icone['height'], $icone['border-radius']]);
        $this->assertSame('600 16px/24px var(--font-sans)', $this->regra('.linha__titulo')['font']);
        $this->assertSame('400 14px/20px var(--font-sans)', $this->regra('.linha__descricao')['font']);
        $this->assertSame('var(--cor-texto-secundario)', $this->regra('.linha__descricao')['color']);
        $this->assertSame('18px', $this->regra('.linha > i')['font-size'], 'seta do Figma');
    }
}
