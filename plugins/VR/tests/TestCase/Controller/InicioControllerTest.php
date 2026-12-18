<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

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
        $this->get('/vr');

        $this->assertResponseCode(403);
        $this->assertResponseNotContains('Início');
    }

    public function testMostraOPerfilEOEstadoVazio(): void
    {
        $view = new AppView();
        $view->setPlugin('VR');
        $view->setTemplatePath('Inicio');
        $html = $view->render('index', false);

        $this->assertStringContainsString('>Início</h1>', $html);
        $this->assertStringContainsString(h(Configure::read('identidade.empresa.nome')), $html);
        $this->assertStringContainsString('Nada lançado ainda', $html);
    }
}
