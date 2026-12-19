<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * bin/cake usuario link_entrada (HU-06): rodado por SSH no servidor, imprime um link de
 * entrada de uso único, válido por 10 minutos. Dados fictícios.
 */
class UsuarioLinkEntradaCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;
    use IntegrationTestTrait;

    private Connection $conexao;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();
        Configure::write('App.fullBaseUrl', 'https://sistema.exemplo.invalido');
    }

    protected function tearDown(): void
    {
        $this->conexao->rollback();
        parent::tearDown();
    }

    private function criarUsuario(): int
    {
        $this->conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);

        return (int)$this->conexao->getDriver()->lastInsertId();
    }

    private function linkImpresso(): string
    {
        $this->assertSame(1, preg_match('#https://sistema\.exemplo\.invalido(/entrar/link\?\S+)#', implode("\n", $this->_out->messages()), $achado));

        return $achado[1];
    }

    public function testImprimeOLinkQueEntra(): void
    {
        $usuario = $this->criarUsuario();

        $this->exec('usuario link_entrada');

        $this->assertExitSuccess();
        $this->assertOutputContains('10 minutos');
        $link = $this->linkImpresso();
        parse_str((string)parse_url($link, PHP_URL_QUERY), $campos);
        $this->enableCsrfToken();
        $this->post('/entrar/link', $campos);
        $this->assertRedirect('/');
        $this->assertSession($usuario, 'Auth.id');
    }

    public function testSemContaAvisa(): void
    {
        $this->exec('usuario link_entrada');

        $this->assertExitError();
        $this->assertErrorContains('bin/cake usuario criar');
    }

    public function testSemOEnderecoDoSistemaAvisa(): void
    {
        $this->criarUsuario();
        Configure::write('App.fullBaseUrl', false);

        $this->exec('usuario link_entrada');

        $this->assertExitError();
        $this->assertErrorContains('APP_FULL_BASE_URL');
    }
}
