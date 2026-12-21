<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use App\View\AppView;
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
        $this->get('/pessoal');

        $this->assertRedirectContains('/entrar?redirect=%2Fpessoal');
    }

    public function testComLoginAbreOInicio(): void
    {
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        try {
            $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
            $usuario = (int)$conexao->getDriver()->lastInsertId();
            $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'pessoal']);
            $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);

            $this->get('/pessoal');

            $this->assertResponseOk();
            $this->assertResponseContains('>Início</h1>');
        } finally {
            $conexao->rollback();
        }
    }

    public function testMostraOEstadoVazio(): void
    {
        $view = new AppView();
        $view->setPlugin('Victor');
        $view->setTemplatePath('Inicio');
        $html = $view->render('index', false);

        // O título e o nome do perfil vêm do layout `perfil` e do menu (MenuControllerTest).
        // Sem contas fixas, o Início chama para o cadastro do checklist (HU-31).
        $this->assertStringContainsString('Nenhuma conta fixa ainda', $html);
        $this->assertStringContainsString('href="/pessoal/contas-fixas/nova"', $html);
    }
}
