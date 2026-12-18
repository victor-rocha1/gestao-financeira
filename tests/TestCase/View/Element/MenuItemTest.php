<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;

/**
 * Item do menu lateral (Figma: Menu/Item e Menu/Item ativo).
 */
class MenuItemTest extends TestCase
{
    public function testItemNormal(): void
    {
        $html = (new AppView())->element('menu_item', ['texto' => 'Início', 'icone' => 'house', 'url' => '/pessoal']);

        $this->assertStringContainsString('class="menu-item"', $html);
        $this->assertStringContainsString('href="/pessoal"', $html);
        $this->assertStringContainsString('ph-house', $html);
        $this->assertStringContainsString('Início', $html);
        $this->assertStringNotContainsString('aria-current', $html);
    }

    public function testItemAtivo(): void
    {
        $html = (new AppView())->element('menu_item', ['texto' => 'Início', 'icone' => 'house', 'url' => '/pessoal', 'ativo' => true]);

        $this->assertStringContainsString('menu-item--ativo', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    public function testEscapaOTexto(): void
    {
        $html = (new AppView())->element('menu_item', ['texto' => '<x>', 'icone' => 'house', 'url' => '/']);

        $this->assertStringContainsString('&lt;x&gt;', $html);
    }

    /**
     * O contorno azul do foco some sobre o menu: no item, ele é branco.
     */
    public function testFocoDoItemAparecesobreOMenu(): void
    {
        $css = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'componentes.css');

        $this->assertMatchesRegularExpression(
            '/\.menu-item:focus-visible\s*\{[^}]*outline-color:\s*var\(--cor-sobre-principal\)/',
            $css,
        );
    }
}
