<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;

/**
 * O MariaDB do computador roda no Docker, na versão combinada (11.4 até saber a da
 * Hostinger), com usuário e senha lidos do .env e o banco de teste criado junto.
 */
class DockerComposeTest extends TestCase
{
    private function arquivo(string $caminho): string
    {
        $this->assertFileExists(ROOT . DS . $caminho);

        return (string)file_get_contents(ROOT . DS . $caminho);
    }

    public function testUsaMariadb114(): void
    {
        $this->assertStringContainsString('image: mariadb:11.4', $this->arquivo('docker-compose.yml'));
    }

    public function testSenhasVemDoEnv(): void
    {
        $compose = $this->arquivo('docker-compose.yml');

        $this->assertStringContainsString('${DB_PASSWORD}', $compose);
        $this->assertStringContainsString('${DB_ROOT_PASSWORD}', $compose);
        $this->assertDoesNotMatchRegularExpression('/PASSWORD:\s*[^$\s]/', $compose);
    }

    public function testCriaOBancoDeTeste(): void
    {
        $this->assertStringContainsString(
            'gestao_financeira_teste',
            $this->arquivo('docker' . DS . 'mariadb' . DS . '01-banco-de-teste.sh'),
        );
    }
}
