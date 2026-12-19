<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * bin/cake usuario trocar_google <email> (HU-06): troca a conta Google autorizada. Grava o
 * e-mail novo, esvazia o google_id (a conta nova se liga na próxima entrada) e encerra as
 * sessões abertas. Dados fictícios.
 */
class UsuarioTrocarGoogleCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    private Connection $conexao;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();
    }

    protected function tearDown(): void
    {
        $this->conexao->rollback();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function conta(): array
    {
        return $this->conexao->execute('SELECT email, google_id, versao_sessao FROM users')->fetch('assoc');
    }

    private function criarUsuario(): void
    {
        $this->conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'antiga@exemplo.invalido', 'google_id' => 'g-antigo']);
    }

    public function testTrocaAContaEEncerraAsSessoes(): void
    {
        $this->criarUsuario();

        $this->exec('usuario trocar_google Nova@Exemplo.INVALIDO');

        $this->assertExitSuccess();
        $this->assertEquals(['email' => 'nova@exemplo.invalido', 'google_id' => null, 'versao_sessao' => 2], $this->conta());
        $this->assertOutputContains('Entrar com o Google');
    }

    public function testRecusaEmailInvalido(): void
    {
        $this->criarUsuario();

        $this->exec('usuario trocar_google nao-e-email');

        $this->assertExitError();
        $this->assertEquals(['email' => 'antiga@exemplo.invalido', 'google_id' => 'g-antigo', 'versao_sessao' => 1], $this->conta());
    }

    public function testSemContaAvisa(): void
    {
        $this->exec('usuario trocar_google nova@exemplo.invalido');

        $this->assertExitError();
        $this->assertErrorContains('bin/cake usuario criar');
    }
}
