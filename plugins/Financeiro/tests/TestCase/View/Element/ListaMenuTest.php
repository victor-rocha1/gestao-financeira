<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use InvalidArgumentException;

/**
 * Lista da tela "Menu" do celular (Figma: Ce-menu e Ce-vr-menu): uma linha por seção,
 * com o ícone na bolinha colorida, o nome e a seta.
 */
class ListaMenuTest extends TestCase
{
    use LerHtmlTrait;

    private const LINHA = "//a[contains(concat(' ', normalize-space(@class), ' '), ' linha ')]";

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadPlugins(['Financeiro']);
    }

    /**
     * @param array<array<string, string>> $itens
     */
    private function lista(array $itens): string
    {
        return (new AppView())->element('Financeiro.navegacao/lista_menu', ['itens' => $itens]);
    }

    public function testLinhasNaOrdemComLinkIconeESeta(): void
    {
        $html = $this->lista([
            ['texto' => 'Alfa', 'icone' => 'receipt', 'url' => '/teste/a'],
            ['texto' => 'Beta', 'icone' => 'bank', 'url' => '/teste/b', 'cor' => 'petroleo'],
        ]);

        $this->assertSame(['Alfa', 'Beta'], $this->textos($html, self::LINHA));
        $this->assertCount(1, $this->nos($html, self::LINHA . "[@href='/teste/a']//i[contains(@class,'ph-receipt')]"));
        $this->assertCount(2, $this->nos($html, self::LINHA . "//i[contains(@class,'ph-caret-right')]"));
    }

    public function testCorDaBolinhaDoIcone(): void
    {
        $html = $this->lista([
            ['texto' => 'Alfa', 'icone' => 'receipt', 'url' => '/teste/a'],
            ['texto' => 'Beta', 'icone' => 'bank', 'url' => '/teste/b', 'cor' => 'petroleo'],
            ['texto' => 'Gama', 'icone' => 'chart-line-up', 'url' => '/teste/c', 'cor' => 'sucesso'],
        ]);

        $this->assertCount(1, $this->nos($html, "//span[contains(@class,'linha__icone--principal')]"));
        $this->assertCount(1, $this->nos($html, "//span[contains(@class,'linha__icone--petroleo')]"));
        $this->assertCount(1, $this->nos($html, "//span[contains(@class,'linha__icone--sucesso')]"));
    }

    public function testCorDesconhecidaFalha(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->lista([['texto' => 'Alfa', 'icone' => 'receipt', 'url' => '/teste/a', 'cor' => 'roxa']]);
    }

    public function testEscapaOTexto(): void
    {
        $html = $this->lista([['texto' => '<b>', 'icone' => 'receipt', 'url' => '/teste/a']]);

        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }
}
