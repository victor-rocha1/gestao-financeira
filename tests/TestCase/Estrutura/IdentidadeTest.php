<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\Core\Configure;
use PHPUnit\Framework\TestCase;

/**
 * Nomes do sistema, da empresa e dos perfis ficam em config/identidade.php.
 */
class IdentidadeTest extends TestCase
{
    public function testDefineOsNomes(): void
    {
        $this->assertSame(
            [
                'sistema' => 'VR Finanças',
                'empresa' => ['nome' => 'VR', 'logo' => 'img/logo-vr.svg'],
                'pessoal' => ['nome' => 'Pessoal', 'foto' => null],
            ],
            Configure::read('identidade'),
        );
    }
}
