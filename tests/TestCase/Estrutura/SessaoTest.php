<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;

/**
 * A sessão termina depois de 24 horas sem uso (decisão do Victor na HU-02).
 */
class SessaoTest extends TestCase
{
    public function testSessaoDuraUmDiaSemUso(): void
    {
        $this->assertSame(1440, Configure::read('Session.timeout'));
    }
}
