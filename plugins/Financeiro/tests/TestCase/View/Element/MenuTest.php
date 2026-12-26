<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Menu (Figma: Co-dashboard e Ce-dashboard): lateral no computador, faixa no tablet e
 * barra no celular. Não conhece nenhum perfil: recebe os itens de quem chama.
 */
class MenuTest extends TestCase
{
    use LerHtmlTrait;

    public const LATERAL = "//aside[contains(@class,'menu-lateral')]//a[contains(@class,'menu-item')]";
    public const BARRA = "//nav[contains(@class,'barra')]//a[contains(@class,'barra__aba')]";

    private AppView $view;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadPlugins(['Financeiro']);
        $this->view = new AppView();
    }

    /**
     * @param array<string, mixed> $troca Parâmetros que mudam no teste.
     */
    private function menu(array $troca = []): string
    {
        return $this->view->element('Financeiro.navegacao/menu', $troca + [
            'perfil' => ['nome' => 'Perfil de teste', 'imagem' => null],
            'trocarPerfil' => '/outro',
            'escolherPerfil' => 'escolher-perfil',
            'lateral' => [
                ['texto' => 'Alfa', 'icone' => 'house', 'url' => '/teste', 'secao' => 'a'],
                ['texto' => 'Beta', 'icone' => 'credit-card', 'url' => '/teste/b', 'secao' => 'b'],
                ['texto' => 'Gama', 'icone' => 'gear', 'url' => '/teste/c', 'secao' => 'c'],
                ['texto' => 'Delta', 'icone' => 'bank', 'url' => '/teste/d', 'secao' => 'd'],
            ],
            'barra' => [
                ['texto' => 'Alfa', 'icone' => 'house', 'url' => '/teste', 'secao' => 'a'],
                ['texto' => 'Bê', 'icone' => 'credit-card', 'url' => '/teste/b', 'secao' => 'b'],
                ['texto' => 'Gama', 'icone' => 'gear', 'url' => '/teste/c', 'secao' => 'c'],
            ],
            'menu' => '/teste/menu',
            'lancar' => '/teste/lancar',
            'secao' => 'a',
        ]);
    }

    public function testLateralTemOsItensNaOrdem(): void
    {
        $html = $this->menu();

        $this->assertSame(['Alfa', 'Beta', 'Gama', 'Delta'], $this->textos($html, self::LATERAL));
        $this->assertCount(1, $this->nos($html, self::LATERAL . "[@href='/teste/b']//i[contains(@class,'ph-credit-card')]"));
        $this->assertCount(1, $this->nos($html, self::LATERAL . "[@href='/teste/d']//i[contains(@class,'ph-bank')]"));
    }

    public function testSecaoAbertaFicaAtivaNaLateralENaBarra(): void
    {
        $html = $this->menu(['secao' => 'b']);

        $this->assertSame(['Beta'], $this->textos($html, self::LATERAL . "[@aria-current='page']"));
        $this->assertSame(['Beta'], $this->textos($html, self::LATERAL . "[contains(@class,'menu-item--ativo')]"));
        $this->assertSame(['Bê'], $this->textos($html, self::BARRA . "[@aria-current='page']"));
        $this->assertSame(['Bê'], $this->textos($html, self::BARRA . "[contains(@class,'barra__aba--ativa')]"));
    }

    public function testBarraTemMenuNoFim(): void
    {
        $html = $this->menu();

        $this->assertSame(['Alfa', 'Bê', 'Gama', 'Menu'], $this->textos($html, self::BARRA));
        $this->assertSame(['Menu'], $this->textos($html, self::BARRA . "[@href='/teste/menu']"));
    }

    public function testMenuDaBarraFicaAtivoNaTelaMenuENasSecoesQueSoEstaoNele(): void
    {
        $this->assertSame(['Menu'], $this->textos($this->menu(['secao' => 'menu']), self::BARRA . "[@aria-current='page']"));
        $this->assertSame(['Menu'], $this->textos($this->menu(['secao' => 'd']), self::BARRA . "[@aria-current='page']"));
        $this->assertSame([], $this->textos($this->menu(['secao' => 'lancar']), self::BARRA . "[@aria-current='page']"));
    }

    public function testCabecalhoMostraOPerfilETrocarPerfil(): void
    {
        $html = $this->menu();
        $perfil = "//aside[contains(@class,'menu-lateral')]//a[contains(@class,'menu-lateral__perfil')][@href='/outro']";

        $this->assertCount(1, $this->nos($html, $perfil . "//*[contains(@class,'bolinha-perfil')]"));
        $this->assertStringContainsString('Perfil de teste', $this->textos($html, $perfil)[0]);
        $this->assertStringContainsString('Trocar perfil', $this->textos($html, $perfil)[0]);
    }

    public function testNomeDoPerfilNaoSeRepeteNoLink(): void
    {
        // A bolinha fica decorativa onde o nome já está escrito ao lado ou no aria-label do link.
        $html = $this->menu();
        $topo = $this->view->fetch('topo');

        $this->assertCount(0, $this->nos($html . $topo, "//a[contains(@class,'menu-lateral__perfil') or contains(@class,'topo__perfil')]//*[@role='img']"));
        $this->assertCount(2, $this->nos($html . $topo, "//*[contains(@class,'bolinha-perfil')][@aria-hidden='true']"));
    }

    public function testBolinhaAbreOPopup(): void
    {
        $html = $this->menu() . $this->view->fetch('topo');
        $bolinhas = $this->nos($html, "//a[contains(@class,'menu-lateral__perfil') or contains(@class,'topo__perfil')]");

        $this->assertCount(2, $bolinhas);
        foreach ($bolinhas as $bolinha) {
            $this->assertSame('dialog', $bolinha->getAttribute('aria-haspopup'));
            $this->assertSame('modal', $bolinha->getAttribute('x-data'));
            $this->assertSame('escolher-perfil', $bolinha->getAttribute('data-modal'));
            // Sem .prevent: o abrir deixa o Ctrl+clique abrir o link numa aba nova.
            $this->assertSame('abrir', $bolinha->getAttribute('x-on:click'));
            $this->assertFalse($bolinha->hasAttribute('x-on:click.prevent'));
            // Sem JavaScript, o link continua levando ao outro perfil.
            $this->assertSame('/outro', $bolinha->getAttribute('href'));
        }
    }

    public function testBarraUsaOAlpineQueEncolhe(): void
    {
        $this->assertCount(1, $this->nos($this->menu(), "//div[contains(@class,'barra-inferior')][@x-data='barra']"));
    }

    public function testBotaoLancarRedondoComNomeAcessivel(): void
    {
        $html = $this->menu();

        $this->assertCount(1, $this->nos($html, "//a[contains(@class,'barra__lancar')][@href='/teste/lancar'][@aria-label='Lançar']"));
        $this->assertCount(0, $this->nos($html, self::BARRA . "[@href='/teste/lancar']"));
    }

    public function testTopoRecebeOLancarEABolinhaDoCelular(): void
    {
        $this->menu();
        $topo = $this->view->fetch('topo');

        $this->assertSame(['Lançar'], $this->textos($topo, "//*[contains(@class,'topo__lancar')]/a[@href='/teste/lancar']"));
        $this->assertCount(1, $this->nos(
            $topo,
            "//a[contains(@class,'topo__perfil')][@href='/outro'][@aria-label='Trocar perfil: Perfil de teste']",
        ));
    }

    public function testTelaComAcaoPropriaTiraOLancarDoTopoMasNaoDaBarra(): void
    {
        $this->view->set('lancarNoTopo', false);
        $html = $this->menu();
        $topo = $this->view->fetch('topo');

        $this->assertCount(0, $this->nos($topo, "//*[contains(@class,'topo__lancar')]"));
        $this->assertCount(1, $this->nos($topo, "//a[contains(@class,'topo__perfil')]"));
        $this->assertCount(1, $this->nos($html, "//a[contains(@class,'barra__lancar')][@href='/teste/lancar']"));
    }

    public function testFaixaDoTabletTemNomeAcessivel(): void
    {
        $html = $this->menu();

        // Na faixa, o texto some só da vista: continua sendo o nome do link e vira a dica do mouse.
        foreach ($this->nos($html, self::LATERAL) as $item) {
            $texto = trim($item->textContent);
            $this->assertNotSame('', $texto);
            $this->assertSame($texto, $item->getAttribute('data-texto'));
        }
        $this->assertCount(4, $this->nos($html, self::LATERAL . "/span[contains(@class,'menu-item__texto')]"));
    }

    public function testEscapaOsTextos(): void
    {
        $html = $this->menu([
            'perfil' => ['nome' => '<i>perfil</i>', 'imagem' => null],
            'lateral' => [['texto' => '<b>', 'icone' => 'house', 'url' => '/teste', 'secao' => 'a']],
        ]);

        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<i>perfil', $html . $this->view->fetch('topo'));
    }
}
