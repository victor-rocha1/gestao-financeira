<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;

/**
 * O MariaDB do computador roda no Docker, na mesma versão da Hostinger (12.3,
 * conferida em 18/12/2026), com usuário e senha lidos do .env e o banco de teste criado junto.
 */
class DockerComposeTest extends TestCase
{
    private function arquivo(string $caminho): string
    {
        $this->assertFileExists(ROOT . DS . $caminho);

        return (string)file_get_contents(ROOT . DS . $caminho);
    }

    public function testUsaOMariadbDaHostinger(): void
    {
        $this->assertStringContainsString('image: mariadb:12.3', $this->arquivo('compose.yaml'));
    }

    public function testSenhasVemDoEnv(): void
    {
        $compose = $this->arquivo('compose.yaml');

        $this->assertStringContainsString('${DB_PASSWORD:?', $compose);
        $this->assertStringContainsString('${DB_ROOT_PASSWORD:?', $compose);
        $this->assertDoesNotMatchRegularExpression('/PASSWORD:\s+[^$\s]/', $compose);
    }

    public function testUmComposeSo(): void
    {
        $this->assertFileDoesNotExist(ROOT . DS . 'docker-compose.yml');
        $this->assertFileDoesNotExist(ROOT . DS . 'docker' . DS . 'mariadb' . DS . '01-banco-de-teste.sh');
    }

    public function testCriaOBancoDeTeste(): void
    {
        $this->assertStringContainsString(
            'gestao_financeira_teste',
            $this->arquivo('docker' . DS . 'mariadb' . DS . 'init' . DS . '01-banco-teste.sh'),
        );
    }
}
