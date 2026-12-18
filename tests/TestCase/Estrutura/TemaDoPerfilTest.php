<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\View\AppView;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Cada perfil troca a cor do menu no seu webroot/css/tema.css.
 */
class TemaDoPerfilTest extends TestCase
{
    use IntegrationTestTrait;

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

    private function tema(string $plugin): string
    {
        $arquivo = ROOT . DS . 'plugins' . DS . $plugin . DS . 'webroot' . DS . 'css' . DS . 'tema.css';
        $this->assertFileExists($arquivo);

        return (string)file_get_contents($arquivo);
    }

    private function layout(?string $plugin): string
    {
        $request = new ServerRequest(['params' => ['plugin' => $plugin, 'controller' => 'Teste', 'action' => 'index']]);

        return (new AppView($request))->renderLayout('<p>tela</p>', 'default');
    }

    public function testOPessoalUsaOMenuAzulMarinho(): void
    {
        $this->assertMatchesRegularExpression('/--cor-menu:\s*#14233F;/i', $this->tema('Victor'));
        $this->assertMatchesRegularExpression('/--cor-menu-ativo:\s*#24385F;/i', $this->tema('Victor'));
    }

    public function testAVrUsaOMenuAzul(): void
    {
        $this->assertMatchesRegularExpression('/--cor-menu:\s*#1A55A8;/i', $this->tema('VR'));
        $this->assertMatchesRegularExpression('/--cor-menu-ativo:\s*#123F80;/i', $this->tema('VR'));
    }

    public function testOLayoutCarregaOTemaDoPerfil(): void
    {
        $esperado = (new AppView())->Html->css('VR.tema');

        $this->assertStringContainsString($esperado, $this->layout('VR'));
    }

    public function testSemPerfilNaoCarregaTema(): void
    {
        $this->assertStringNotContainsString('css/tema.css', $this->layout(null));
    }

    public function testOTemaEServidoPeloSistema(): void
    {
        preg_match('/href="([^"]+)"/', (new AppView())->Html->css('Victor.tema'), $href);

        $this->get($href[1]);

        $this->assertResponseOk();
        $this->assertResponseContains('--cor-menu');
    }
}
