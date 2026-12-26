<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;

/**
 * Bolinha do perfil (Figma: Perfis). Não conhece nenhum perfil: recebe os dados.
 */
class BolinhaPerfilTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadPlugins(['Financeiro']);
    }

    public function testComImagem(): void
    {
        $html = (new AppView())->element('Financeiro.navegacao/bolinha_perfil', ['nome' => 'Empresa de teste', 'imagem' => 'img/logo-vr.svg']);

        $this->assertStringContainsString('class="bolinha-perfil"', $html);
        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString('aria-label="Empresa de teste"', $html);
        $this->assertMatchesRegularExpression('/<img[^>]*src="[^"]*logo-vr\.svg"[^>]*alt=""/', $html);
    }

    public function testSemImagemUsaIcone(): void
    {
        $html = (new AppView())->element('Financeiro.navegacao/bolinha_perfil', ['nome' => 'Pessoal']);

        $this->assertStringContainsString('ph-user', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function testEscapaONome(): void
    {
        $html = (new AppView())->element('Financeiro.navegacao/bolinha_perfil', ['nome' => '<x>']);

        $this->assertStringContainsString('&lt;x&gt;', $html);
    }

    public function testDecorativaNaoTemNome(): void
    {
        $html = (new AppView())->element('Financeiro.navegacao/bolinha_perfil', ['nome' => 'Pessoal', 'decorativa' => true]);

        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringNotContainsString('role="img"', $html);
        $this->assertStringNotContainsString('aria-label', $html);
    }
}
