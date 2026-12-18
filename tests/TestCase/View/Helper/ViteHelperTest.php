<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Helper;

use App\View\Helper\ViteHelper;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Cake\View\View;
use RuntimeException;

/**
 * O helper lê o manifesto do Vite (npm run build) e gera as tags do CSS e do JS.
 */
class ViteHelperTest extends TestCase
{
    private ViteHelper $vite;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Vite.manifesto', TESTS . 'Fixture' . DS . 'vite' . DS . 'manifest.json');
        $this->vite = new ViteHelper(new View());
    }

    protected function tearDown(): void
    {
        Configure::delete('Vite.manifesto');
        parent::tearDown();
    }

    public function testGeraOLinkDoCss(): void
    {
        $html = $this->vite->recursos(['resources/css/app.css']);

        $this->assertStringContainsString('<link rel="stylesheet" href="/build/assets/app-teste.css"', $html);
    }

    public function testGeraOScriptDoJs(): void
    {
        $html = $this->vite->recursos(['resources/js/app.js']);

        $this->assertMatchesRegularExpression('#<script(?=[^>]*\btype="module")(?=[^>]*\bsrc="/build/assets/app-teste\.js")[^>]*></script>#', $html);
    }

    public function testFalhaSemManifesto(): void
    {
        Configure::write('Vite.manifesto', TESTS . 'Fixture' . DS . 'vite' . DS . 'nao-existe.json');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('npm run build');

        $this->vite->recursos(['resources/css/app.css']);
    }

    public function testFalhaComEntradaForaDoManifesto(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('resources/css/outro.css');

        $this->vite->recursos(['resources/css/outro.css']);
    }
}
