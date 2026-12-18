<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\View\AppView;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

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
        // Sem isso, o teste dependia de outro ter carregado os plugins antes.
        $this->loadPlugins(['Victor', 'VR']);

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
        $html = $this->layout('VR');
        $esperado = (new AppView())->Html->css('VR.tema');

        $this->assertStringContainsString($esperado, $html);
    }

    public function testSemPerfilNaoCarregaTema(): void
    {
        $this->assertStringNotContainsString('css/tema.css', $this->layout(null));
    }

    public function testOTemaEServidoPeloSistema(): void
    {
        $this->get('/victor/css/tema.css');

        $this->assertResponseOk();
        $this->assertResponseContains('--cor-menu');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function perfis(): array
    {
        return ['Victor' => ['Victor'], 'VR' => ['VR']];
    }

    /**
     * O tema entra depois do CSS do Vite: o que ele troca no claro vence o escuro
     * do cores.css. Por isso, o que o escuro troca precisa ser redefinido no tema.
     */
    #[DataProvider('perfis')]
    public function testOTemaRedefineNoEscuroOQueOEscuroTroca(string $plugin): void
    {
        $cores = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'cores.css');
        $escuroDoSistema = (string)strstr($cores, 'prefers-color-scheme: dark');
        $tema = $this->tema($plugin);
        $escuroDoTema = (string)strstr($tema, 'prefers-color-scheme: dark');
        $claroDoTema = substr($tema, 0, strlen($tema) - strlen($escuroDoTema));

        preg_match_all('/(--cor-[a-z0-9-]+)\s*:/', $claroDoTema, $trocadas);
        foreach ($trocadas[1] as $variavel) {
            if (str_contains($escuroDoSistema, $variavel . ':')) {
                $this->assertStringContainsString($variavel . ':', $escuroDoTema, "$plugin: $variavel sem valor no escuro");
            }
        }
    }

    public function testOPessoalUsaOMenuEscuroDoDesign(): void
    {
        $escuro = (string)strstr($this->tema('Victor'), 'prefers-color-scheme: dark');

        $this->assertMatchesRegularExpression('/--cor-menu:\s*#0F192C/i', $escuro);
    }
}
