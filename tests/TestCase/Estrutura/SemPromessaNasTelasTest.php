<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * O sistema está completo (lista de 22/12/2026): nenhuma tela promete algo para depois. Vale
 * para templates, código e JavaScript.
 */
class SemPromessaNasTelasTest extends TestCase
{
    private const PROMESSAS = '/em breve|mvp\s*[23]|próxima etapa|proxima etapa|ainda não disponível|história futura|em construção/iu';

    public function testNenhumaTelaPrometeParaDepois(): void
    {
        $pastas = array_merge(
            [ROOT . DS . 'templates', ROOT . DS . 'src', ROOT . DS . 'resources'],
            glob(ROOT . DS . 'plugins' . DS . '*' . DS . '{templates,src}', GLOB_BRACE) ?: [],
        );
        $achados = [];
        $vistos = 0;
        foreach ($pastas as $pasta) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS)) as $arquivo) {
                if (!in_array($arquivo->getExtension(), ['ctp', 'php', 'js', 'css'], true)) {
                    continue;
                }
                $vistos++;
                foreach (file($arquivo->getPathname()) ?: [] as $numero => $linha) {
                    if (preg_match(self::PROMESSAS, $linha)) {
                        $achados[] = substr($arquivo->getPathname(), strlen(ROOT) + 1) . ':' . ($numero + 1);
                    }
                }
            }
        }

        $this->assertGreaterThan(100, $vistos);
        $this->assertSame([], $achados);
    }
}
