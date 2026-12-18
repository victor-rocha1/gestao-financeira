<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use App\View\AppView;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * O Início do perfil só abre com login e com o perfil conferido pelo middleware.
 */
class InicioControllerTest extends TestCase
{
    use IntegrationTestTrait;

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->get('/vr');

        $this->assertRedirectContains('/entrar?redirect=%2Fvr');
    }

    public function testComLoginAbreOInicio(): void
    {
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        try {
            $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
            $usuario = (int)$conexao->getDriver()->lastInsertId();
            $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'vr']);
            $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);

            $this->get('/vr');

            $this->assertResponseOk();
            $this->assertResponseContains('>Início</h1>');
        } finally {
            $conexao->rollback();
        }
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
