<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;

/**
 * Ícones Phosphor: um lugar só, com o nome validado.
 */
class IconeTest extends TestCase
{
    public function testGeraOIconeEmNegrito(): void
    {
        $html = (new AppView())->element('icone', ['nome' => 'house']);

        $this->assertStringContainsString('class="ph-bold ph-house"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }

    public function testGeraOIconePreenchido(): void
    {
        $html = (new AppView())->element('icone', ['nome' => 'house', 'preenchido' => true]);

        $this->assertStringContainsString('class="ph-fill ph-house"', $html);
    }

    public function testRecusaNomeInvalido(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AppView())->element('icone', ['nome' => 'car" onclick="x']);
    }
}
