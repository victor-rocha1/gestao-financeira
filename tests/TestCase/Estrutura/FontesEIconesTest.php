<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Archivo e ícones Phosphor vêm de pacotes npm e saem no build: nada de CDN.
 */
class FontesEIconesTest extends TestCase
{
    public function testUsaArchivoEPhosphorDoNpm(): void
    {
        $pacote = json_decode((string)file_get_contents(ROOT . DS . 'package.json'), true);
        $css = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'app.css');

        $this->assertArrayHasKey('@fontsource-variable/archivo', $pacote['dependencies'] ?? []);
        $this->assertArrayHasKey('@phosphor-icons/web', $pacote['dependencies'] ?? []);
        $this->assertStringContainsString("@import '@fontsource-variable/archivo';", $css);
        $this->assertStringContainsString("@import '@phosphor-icons/web/bold';", $css);
        $this->assertStringContainsString("@import '@phosphor-icons/web/fill';", $css);
        $this->assertMatchesRegularExpression("/--font-sans:\s*'Archivo Variable'/", $css);
    }

    public function testNaoUsaCdn(): void
    {
        $pastas = [ROOT . DS . 'resources', ROOT . DS . 'templates' . DS . 'layout'];
        $violacoes = [];
        foreach ($pastas as $pasta) {
            $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($arquivos as $arquivo) {
                foreach (file($arquivo->getPathname()) ?: [] as $numero => $linha) {
                    // Só onde algo é carregado: src, href, url() e @import (comentários não contam).
                    if (preg_match('#(src|href)\s*=\s*["\']?(https?:)?//|url\(\s*["\']?(https?:)?//|@import\s+(url\()?["\']?(https?:)?//#i', $linha)) {
                        $violacoes[] = $arquivo->getFilename() . ':' . ($numero + 1);
                    }
                }
            }
        }

        $this->assertSame([], $violacoes);
    }
}
