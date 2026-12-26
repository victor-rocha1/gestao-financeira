<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;

/**
 * A sessão termina depois de 7 dias sem uso (decisão do Victor em 26/12/2026; antes, 24 horas).
 */
class SessaoTest extends TestCase
{
    public function testSessaoDuraSeteDiasSemUso(): void
    {
        $this->assertSame(7 * 24 * 60, Configure::read('Session.timeout'));
    }

    public function testSessoesFicamNaPastaDoSistemaComLimpezaPropria(): void
    {
        // A pasta padrão do servidor pode ser limpa por uma rotina do servidor a cada ~24 min,
        // o que cortaria os 7 dias. Em tmp/sessions, quem limpa é o próprio PHP.
        $this->assertSame('cake', Configure::read('Session.defaults'));
        $this->assertSame(1, Configure::read('Session.ini')['session.gc_probability'] ?? null);
        $this->assertSame(100, Configure::read('Session.ini')['session.gc_divisor'] ?? null);
    }

    public function testCookieDaSessaoNaoMorreAoFecharONavegador(): void
    {
        $this->assertSame(7 * 86400, Configure::read('Session.ini')['session.cookie_lifetime'] ?? null);
    }
}
