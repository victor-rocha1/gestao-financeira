<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use App\View\AppView;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * O Início do perfil só abre com o perfil conferido pelo middleware.
 */
class InicioControllerTest extends TestCase
{
    use IntegrationTestTrait;

    public function testSemUsuarioNaoAbre(): void
    {
        $this->get('/pessoal');

        $this->assertResponseCode(403);
        $this->assertResponseNotContains('Início');
    }

    public function testMostraOPerfilEOEstadoVazio(): void
    {
        $view = new AppView();
        $view->setPlugin('Victor');
        $view->setTemplatePath('Inicio');
        $html = $view->render('index', false);

        $this->assertStringContainsString('>Início</h1>', $html);
        $this->assertStringContainsString(h(Configure::read('identidade.pessoal.nome')), $html);
        $this->assertStringContainsString('Nada lançado ainda', $html);
    }
}
