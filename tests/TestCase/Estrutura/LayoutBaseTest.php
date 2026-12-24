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

    public function testIconeDaAbaEAMarcaDoSistema(): void
    {
        $this->assertMatchesRegularExpression('#<link href="/favicon\.ico\?v=\d+" type="image/x-icon" rel="icon">#', $this->renderizar());
        // O ícone do CakePHP, que vinha no esqueleto.
        $this->assertNotSame('af4d1b558628e5ff363127313cfcc410', md5_file(WWW_ROOT . 'favicon.ico'));
        // A logo como ela é, sem quadrado atrás: o canto é transparente e todo ponto cheio tem o
        // azul do logo-vr.svg. Cada tamanho do ícone é uma lista de pontos BGRA depois de 40 bytes.
        $icone = (string)file_get_contents(WWW_ROOT . 'favicon.ico');
        $quantos = unpack('v', $icone, 4)[1];
        $this->assertSame(3, $quantos);
        for ($i = 0; $i < $quantos; $i++) {
            $quadro = unpack('Clargura/Caltura/x6/Vtamanho/Vonde', $icone, 6 + 16 * $i);
            $pontos = str_split(substr($icone, $quadro['onde'] + 40, $quadro['largura'] * $quadro['altura'] * 4), 4);
            $this->assertSame(0, ord($pontos[0][3]));
            $cheios = array_unique(array_map(
                fn(string $ponto): string => strtoupper(bin2hex(strrev(substr($ponto, 0, 3)))),
                array_filter($pontos, fn(string $ponto): bool => ord($ponto[3]) === 255),
            ));
            $this->assertSame(['2167C8'], array_values($cheios));
        }
    }
}
