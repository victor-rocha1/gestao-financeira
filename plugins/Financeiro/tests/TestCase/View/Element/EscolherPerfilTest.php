<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Popup "Qual perfil abrir?" (Figma: Co-trocar-perfil e Ce-trocar-perfil). Não conhece
 * nenhum perfil: recebe a lista pronta, com o destino de cada um.
 */
class EscolherPerfilTest extends TestCase
{
    use LerHtmlTrait;

    private const CARTAO = "//a[contains(@class,'escolher-perfil__cartao')]";

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadPlugins(['Financeiro']);
    }

    /**
     * @param array<array<string, mixed>>|null $perfis
     */
    private function popup(?array $perfis = null): string
    {
        return (new AppView())->element('Financeiro.navegacao/escolher_perfil', [
            'id' => 'escolher-perfil',
            'perfis' => $perfis ?? [
                ['nome' => 'Alfa', 'imagem' => null, 'descricao' => 'Do alfa', 'url' => '/alfa/x', 'aberto' => true],
                ['nome' => 'Beta', 'imagem' => 'img/logo-vr.svg', 'descricao' => 'Do beta', 'url' => '/beta/x', 'aberto' => false],
            ],
        ]);
    }

    public function testDialogoEmVidroComTitulo(): void
    {
        $html = $this->popup();

        $this->assertCount(1, $this->nos($html, "//dialog[@id='escolher-perfil'][contains(@class,'modal--vidro')]"));
        $this->assertSame(['Qual perfil abrir?'], $this->textos($html, '//dialog//h2'));
        $this->assertCount(1, $this->nos($html, "//dialog//button[@aria-label='Fechar']"));
    }

    public function testCartoesNaOrdemComNomeEDescricao(): void
    {
        $html = $this->popup();

        $this->assertSame(['Alfa', 'Beta'], $this->textos($html, self::CARTAO . "//*[contains(@class,'escolher-perfil__nome')]"));
        $this->assertSame(
            ['Aberto agora', 'Do beta'],
            $this->textos($html, self::CARTAO . "//*[contains(@class,'escolher-perfil__descricao')]"),
        );
    }

    public function testPerfilAbertoMarcadoEFechaOPopup(): void
    {
        $html = $this->popup();
        $aberto = $this->nos($html, self::CARTAO . "[@aria-current='true']");

        $this->assertCount(1, $aberto);
        $this->assertStringContainsString('escolher-perfil__cartao--aberto', $aberto[0]->getAttribute('class'));
        $this->assertSame('fechar', $aberto[0]->getAttribute('x-on:click.prevent'));
        $this->assertStringContainsString('Alfa', $aberto[0]->textContent);
    }

    public function testOutroPerfilLevaAoDestino(): void
    {
        $outro = $this->nos($this->popup(), self::CARTAO . "[not(@aria-current)]");

        $this->assertCount(1, $outro);
        $this->assertSame('/beta/x', $outro[0]->getAttribute('href'));
        $this->assertSame('', $outro[0]->getAttribute('x-on:click.prevent'));
    }

    public function testBolinhaDecorativa(): void
    {
        $html = $this->popup();

        $this->assertCount(2, $this->nos($html, self::CARTAO . "//*[contains(@class,'bolinha-perfil')][@aria-hidden='true']"));
        $this->assertCount(1, $this->nos($html, self::CARTAO . "//img[contains(@src,'logo-vr.svg')]"));
    }

    public function testEscapaOsTextos(): void
    {
        $html = $this->popup([
            ['nome' => '<b>', 'imagem' => null, 'descricao' => '<i>', 'url' => '/alfa', 'aberto' => false],
        ]);

        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<i>', $html);
    }
}
