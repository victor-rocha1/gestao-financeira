<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\Core\Configure;
use PHPUnit\Framework\TestCase;

/**
 * Base do projeto: versão do CakePHP, fuso e idioma.
 */
class AplicacaoTest extends TestCase
{
    public function testRodaNoCakephp54(): void
    {
        $this->assertStringStartsWith('5.4', Configure::version());
    }

    public function testUsaOFusoDeSaoPaulo(): void
    {
        $this->assertSame('America/Sao_Paulo', Configure::read('App.defaultTimezone'));
        $this->assertSame('America/Sao_Paulo', date_default_timezone_get());
    }

    public function testUsaOPortuguesDoBrasil(): void
    {
        $this->assertSame('pt_BR', Configure::read('App.defaultLocale'));
    }
}
