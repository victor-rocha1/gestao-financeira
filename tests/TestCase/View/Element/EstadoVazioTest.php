<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;

/**
 * Estado vazio: diz o que vai aparecer ali (página Design, Estados e privacidade).
 */
class EstadoVazioTest extends TestCase
{
    public function testMostraTituloETexto(): void
    {
        $html = (new AppView())->element('estado_vazio', [
            'titulo' => 'Nada lançado ainda',
            'texto' => 'O resumo aparece aqui.',
        ]);

        $this->assertStringContainsString('class="estado-vazio"', $html);
        $this->assertStringContainsString('<p class="estado-vazio__titulo">Nada lançado ainda</p>', $html);
        $this->assertStringContainsString('<p class="estado-vazio__texto">O resumo aparece aqui.</p>', $html);
    }

    public function testEscapaOTexto(): void
    {
        $html = (new AppView())->element('estado_vazio', ['titulo' => '<b>x</b>', 'texto' => '<i>y</i>']);

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<i>', $html);
    }
}
