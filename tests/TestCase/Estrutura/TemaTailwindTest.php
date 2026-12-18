<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;

/**
 * O Tailwind só lê variáveis CSS (--cor-*), e o Alpine é a versão CSP.
 */
class TemaTailwindTest extends TestCase
{
    private function css(): string
    {
        return (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'app.css');
    }

    /**
     * @return array<string, string>
     */
    private function coresDoTema(): array
    {
        preg_match_all('/^\s*(--color-[a-z0-9-]+)\s*:\s*([^;]+);/m', $this->css(), $partes, PREG_SET_ORDER);

        return array_column(array_map(fn(array $parte): array => [$parte[1], trim($parte[2])], $partes), 1, 0);
    }

    public function testTodaCorVemDeUmaVariavel(): void
    {
        foreach ($this->coresDoTema() as $nome => $valor) {
            $this->assertMatchesRegularExpression('/^var\(--cor-[a-z0-9-]+\)$/', $valor, "$nome tem cor fixa: $valor");
        }
    }

    public function testOTailwindLeAsTelasDoAppEDosPlugins(): void
    {
        $this->assertStringContainsString("@source '../../templates/**/*.ctp';", $this->css());
        $this->assertStringContainsString("@source '../../plugins/**/*.{php,ctp}';", $this->css());
        $this->assertStringNotContainsString('blade', $this->css());
    }

    public function testOAlpineEAVersaoCsp(): void
    {
        $js = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'js' . DS . 'app.js');
        $pacote = json_decode((string)file_get_contents(ROOT . DS . 'package.json'), true);

        $this->assertStringContainsString("from '@alpinejs/csp'", $js);
        $this->assertArrayHasKey('@alpinejs/csp', $pacote['dependencies'] ?? []);
    }
}
