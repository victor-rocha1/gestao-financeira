<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Depois do login, a entrada abre o último perfil usado naquele aparelho (cookie ultimo_perfil).
 */
class EntradaControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session(['Auth' => ['id' => 1]]);
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->session(['Auth' => null]);
        $this->get('/');

        $this->assertRedirectContains('/entrar');
    }

    public function testSemCookieAbreOPessoal(): void
    {
        $this->get('/');

        $this->assertRedirect('/pessoal');
    }

    public function testAbreOUltimoPerfil(): void
    {
        $this->cookie('ultimo_perfil', 'vr');
        $this->get('/');

        $this->assertRedirect('/vr');
    }

    public function testCookieEstranhoAbreOPessoal(): void
    {
        $this->cookie('ultimo_perfil', '//exemplo.invalido');
        $this->get('/');

        $this->assertRedirect('/pessoal');
    }
}
