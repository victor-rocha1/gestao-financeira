<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Cor fixa só nas paletas: resources/css/cores.css e o tema.css de cada perfil.
 * Em componente, tela, CSS ou JS, a cor vem sempre de uma variável.
 */
class CorFixaTest extends TestCase
{
    private const PALETAS = [
        'resources/css/cores.css',
        'plugins/Victor/webroot/css/tema.css',
        'plugins/VR/webroot/css/tema.css',
    ];

    /**
     * @return array<string>
     */
    private function arquivos(): array
    {
        $pastas = array_merge(
            [ROOT . DS . 'resources' . DS . 'css', ROOT . DS . 'resources' . DS . 'js', ROOT . DS . 'templates'],
            glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'templates') ?: [],
            glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'webroot' . DS . 'css') ?: [],
        );
        $arquivos = [];
        foreach ($pastas as $pasta) {
            $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterador as $arquivo) {
                if (in_array($arquivo->getExtension(), ['php', 'ctp', 'css', 'js'], true)) {
                    $arquivos[] = $arquivo->getPathname();
                }
            }
        }

        return $arquivos;
    }

    public function testNenhumaCorFixaForaDasPaletas(): void
    {
        $violacoes = [];
        foreach ($this->arquivos() as $caminho) {
            $relativo = str_replace(DS, '/', substr($caminho, strlen(ROOT) + 1));
            if (in_array($relativo, self::PALETAS, true)) {
                continue;
            }
            foreach (file($caminho) ?: [] as $numero => $linha) {
                if (preg_match('/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i', $linha)) {
                    $violacoes[] = "$relativo:" . ($numero + 1) . ' ' . trim($linha);
                }
            }
        }

        $this->assertSame([], $violacoes, 'Use uma variável --cor-* no lugar da cor fixa.');
    }
}
