<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\Test\BancoDeTeste;
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Sqlite;
use Cake\Datasource\ConnectionManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use function Cake\Core\env;

/**
 * Os testes nunca podem tocar no banco principal.
 * Só o último conecta no banco: os outros conferem a configuração.
 */
class BancoDeTesteTest extends TestCase
{
    public function testUsaOBancoDeTeste(): void
    {
        $config = ConnectionManager::get('test')->config();

        $this->assertSame('gestao_financeira_teste', $config['database']);
        $this->assertSame(Mysql::class, $config['driver']);
        $this->assertArrayNotHasKey('url', $config);
    }

    public function testOPrincipalEOMariadbDoSistema(): void
    {
        $config = (require CONFIG . 'app.php')['Datasources']['default'];

        $this->assertSame(Mysql::class, $config['driver']);
        $this->assertSame('utf8mb4', $config['encoding']);
        $this->assertSame(env('DB_DATABASE', 'gestao_financeira'), $config['database']);
        $this->assertSame(env('DB_HOST', '127.0.0.1'), $config['host']);
    }

    public function testNosTestesOPrincipalTambemApontaParaOTeste(): void
    {
        $this->assertSame('gestao_financeira_teste', ConnectionManager::get('default')->config()['database']);
    }

    public function testAceitaOBancoDeTeste(): void
    {
        BancoDeTeste::garantir('gestao_financeira_teste');

        $this->addToAssertionCount(1);
    }

    public function testAbortaComOutroBanco(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('gestao_financeira_teste');

        BancoDeTeste::garantir('gestao_financeira');
    }

    public function testRecusaOutroDriver(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('driver Mysql');

        BancoDeTeste::garantir('gestao_financeira_teste', Sqlite::class);
    }

    public function testAceitaMysql(): void
    {
        BancoDeTeste::garantir('gestao_financeira_teste', Mysql::class);

        $this->addToAssertionCount(1);
    }

    public function testOsTestesRodamNoMariadb(): void
    {
        $versao = ConnectionManager::get('test')->execute('SELECT VERSION()')->fetchColumn(0);

        $this->assertStringContainsString('MariaDB', (string)$versao);
    }
}
