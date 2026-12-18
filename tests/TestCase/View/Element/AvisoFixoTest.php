<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;

/**
 * Aviso fixo dentro de um cartão (Figma: aviso da tela de entrada).
 */
class AvisoFixoTest extends TestCase
{
    /**
     * @param array<string, mixed> $dados
     */
    private function aviso(array $dados): string
    {
        return (new AppView())->element('aviso_fixo', $dados);
    }

    public function testErroTemIconeDeAlertaETituloETexto(): void
    {
        $html = $this->aviso(['tipo' => 'erro', 'titulo' => 'Título de teste', 'texto' => 'Texto de teste.']);

        $this->assertStringContainsString('class="aviso-fixo aviso-fixo--erro"', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('ph-fill ph-warning', $html);
        $this->assertStringContainsString('<p class="aviso-fixo__titulo">Título de teste</p>', $html);
        $this->assertStringContainsString('<p class="aviso-fixo__texto">Texto de teste.</p>', $html);
    }

    public function testInfoTemIconeDeConfirmacao(): void
    {
        $html = $this->aviso(['tipo' => 'info', 'titulo' => 'Título de teste']);

        $this->assertStringContainsString('class="aviso-fixo aviso-fixo--info"', $html);
        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('ph-fill ph-check-circle', $html);
    }

    public function testSemTextoMostraSoOTitulo(): void
    {
        $html = $this->aviso(['tipo' => 'erro', 'titulo' => 'Título de teste']);

        $this->assertStringNotContainsString('aviso-fixo__texto', $html);
    }

    public function testEscapaTituloETexto(): void
    {
        $html = $this->aviso(['tipo' => 'erro', 'titulo' => '<b>', 'texto' => '<i>']);

        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringContainsString('&lt;i&gt;', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function testTipoDesconhecidoRecusa(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->aviso(['tipo' => 'outro', 'titulo' => 'Título de teste']);
    }
}
