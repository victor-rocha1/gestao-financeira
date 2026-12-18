<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\View\AppView;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;

/**
 * Layout base: idioma, título vindo da identidade e CSS e JS do Vite.
 */
class LayoutBaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Vite.manifesto', TESTS . 'Fixture' . DS . 'vite' . DS . 'manifest.json');
    }

    protected function tearDown(): void
    {
        Configure::delete('Vite.manifesto');
        parent::tearDown();
    }

    private function renderizar(): string
    {
        return (new AppView())->renderLayout('<p>conteudo da tela</p>', 'default');
    }

    public function testUsaONomeDoSistemaNoTitulo(): void
    {
        Configure::write('identidade.sistema', 'Nome de teste');

        $html = $this->renderizar();

        $this->assertStringContainsString('<html lang="pt-BR">', $html);
        $this->assertStringContainsString('<title>Nome de teste</title>', $html);
    }

    public function testCarregaOCssEOJsDoVite(): void
    {
        $html = $this->renderizar();

        $this->assertStringContainsString('/build/assets/app-teste.css', $html);
        $this->assertStringContainsString('/build/assets/app-teste.js', $html);
        $this->assertStringContainsString('<p>conteudo da tela</p>', $html);
    }

    public function testNaoUsaOCssDoEsqueleto(): void
    {
        $html = $this->renderizar();

        $this->assertStringNotContainsString('cake.css', $html);
        $this->assertStringNotContainsString('milligram', $html);
    }
}
