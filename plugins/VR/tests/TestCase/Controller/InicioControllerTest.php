<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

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
            $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'vr', 'abertura_concluida_em' => '2026-12-31 12:00:00']);
            $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);

            $this->get('/vr');

            $this->assertResponseOk();
            $hoje = \Cake\I18n\Date::today();
            $this->assertResponseContains('>' . \App\Apoio\Formatador::formatarMes($hoje->year, $hoje->month) . '</h1>');
        } finally {
            $conexao->rollback();
        }
    }
}
