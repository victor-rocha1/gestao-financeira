<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\TestSuite\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * O que passa por fora do Behavior PorPerfil fica proibido no código do sistema:
 * cache de consulta (devolve o resultado guardado por outro perfil) e gravação em
 * lote ou direta (updateAll, deleteAll, insertQuery, updateQuery, deleteQuery), que não
 * dispara o Behavior.
 * Comentários não contam.
 */
class EscopoDoPerfilTest extends TestCase
{
    private const PROIBIDOS = '/->cache\(|\bcache:|->(updateAll|deleteAll|insertQuery|updateQuery|deleteQuery)\(/';

    public function testNenhumAtalhoForaDoPerfil(): void
    {
        $pastas = array_merge([ROOT . DS . 'src'], glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'src') ?: []);
        $violacoes = [];
        foreach ($pastas as $pasta) {
            $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($arquivos as $arquivo) {
                if ($arquivo->getExtension() !== 'php') {
                    continue;
                }
                foreach (file($arquivo->getPathname()) ?: [] as $numero => $linha) {
                    $codigo = ltrim($linha);
                    if (str_starts_with($codigo, '*') || str_starts_with($codigo, '//') || str_starts_with($codigo, '/*')) {
                        continue;
                    }
                    if (preg_match(self::PROIBIDOS, $linha)) {
                        $violacoes[] = substr($arquivo->getPathname(), strlen(ROOT) + 1) . ':' . ($numero + 1);
                    }
                }
            }
        }

        $this->assertSame([], $violacoes, 'Cache de consulta e gravação em lote passam por fora do perfil.');
    }
}
