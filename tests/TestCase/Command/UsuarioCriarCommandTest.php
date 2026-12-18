<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * bin/cake usuario criar: cadastra a única conta que pode entrar. Dados fictícios.
 */
class UsuarioCriarCommandTest extends TestCase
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
     * @return array<int, array<string, mixed>>
     */
    private function usuarios(): array
    {
        return $this->conexao->execute('SELECT email, name, google_id FROM users')->fetchAll('assoc');
    }

    public function testCriaAContaAutorizada(): void
    {
        $this->exec('usuario criar pessoa@exemplo.invalido "Pessoa de teste"');

        $this->assertExitSuccess();
        $this->assertSame(
            [['email' => 'pessoa@exemplo.invalido', 'name' => 'Pessoa de teste', 'google_id' => null]],
            $this->usuarios(),
        );
        $this->assertOutputContains('bin/cake seeds run -p Victor');
        $this->assertOutputContains('bin/cake seeds run -p VR');
    }

    public function testGuardaOEmailEmMinusculas(): void
    {
        $this->exec('usuario criar Pessoa@Exemplo.INVALIDO "Pessoa de teste"');

        $this->assertExitSuccess();
        $this->assertSame('pessoa@exemplo.invalido', $this->usuarios()[0]['email']);
    }

    public function testRecusaEmailInvalido(): void
    {
        $this->exec('usuario criar nao-e-email "Pessoa de teste"');

        $this->assertExitError();
        $this->assertSame([], $this->usuarios());
    }

    public function testRecusaSegundoUsuario(): void
    {
        $this->exec('usuario criar pessoa@exemplo.invalido "Pessoa de teste"');
        $this->exec('usuario criar outra@exemplo.invalido "Outra pessoa"');

        $this->assertExitError();
        $this->assertErrorContains('O sistema tem uma conta só');
        $this->assertCount(1, $this->usuarios());
    }
}
