<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;

/**
 * O .env.example vai para o repositório público: nenhum valor sensível.
 */
class EnvExampleTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private function variaveis(): array
    {
        $arquivo = ROOT . DS . '.env.example';
        $this->assertFileExists($arquivo);

        $variaveis = [];
        foreach (file($arquivo, FILE_IGNORE_NEW_LINES) ?: [] as $linha) {
            if (preg_match('/^\s*(?:export\s+)?([A-Z0-9_]+)=(.*)$/', $linha, $partes)) {
                $variaveis[$partes[1]] = trim($partes[2], " \t\"'");
            }
        }

        return $variaveis;
    }

    public function testNaoTemValorEmNenhumaChaveSensivel(): void
    {
        $sensiveis = array_filter(
            $this->variaveis(),
            fn(string $nome): bool => (bool)preg_match('/(PASSWORD|SECRET|SALT|KEY|TOKEN|CLIENT_ID|CHAVE)$/', $nome),
            ARRAY_FILTER_USE_KEY,
        );

        $this->assertNotEmpty($sensiveis, 'Nenhuma chave sensível encontrada no .env.example.');
        foreach ($sensiveis as $nome => $valor) {
            $this->assertSame('', $valor, "$nome deveria estar vazio no .env.example.");
        }
    }

    public function testApontaParaOMariadbLocal(): void
    {
        $variaveis = $this->variaveis();

        $this->assertSame('127.0.0.1', $variaveis['DB_HOST'] ?? null);
        $this->assertSame('3306', $variaveis['DB_PORT'] ?? null);
        $this->assertSame('gestao_financeira', $variaveis['DB_DATABASE'] ?? null);
        foreach (['DB_USERNAME', 'DB_PASSWORD', 'DB_ROOT_PASSWORD'] as $nome) {
            $this->assertArrayHasKey($nome, $variaveis);
            $this->assertSame('', $variaveis[$nome], "$nome deveria estar vazio no .env.example.");
        }
    }

    public function testTemAsChavesDoGoogleVazias(): void
    {
        $variaveis = $this->variaveis();

        foreach (['GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET'] as $nome) {
            $this->assertArrayHasKey($nome, $variaveis);
            $this->assertSame('', $variaveis[$nome], "$nome deveria estar vazio no .env.example.");
        }
    }
}
