<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Link de emergência e troca da conta Google (HU-06) não aparecem na interface: nascem só dos
 * comandos, rodados por SSH no servidor. Nenhuma tela, CSS ou JavaScript cita o link ou os
 * comandos. A tela de confirmação do link recebe o endereço do controller.
 */
class LinkDeEmergenciaForaDaInterfaceTest extends TestCase
{
    private const PROIBIDOS = ['entrar/link', 'link_entrada', 'trocar_google'];

    public function testNenhumaTelaCitaOLinkNemOsComandos(): void
    {
        $vistos = 0;
        foreach ([ROOT . DS . 'templates', ROOT . DS . 'plugins', ROOT . DS . 'resources'] as $pasta) {
            $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS));
            foreach ($arquivos as $arquivo) {
                if (!in_array($arquivo->getExtension(), ['ctp', 'php', 'css', 'js'], true) || str_contains($arquivo->getPathname(), DS . 'tests' . DS)) {
                    continue;
                }
                $vistos++;
                $texto = (string)file_get_contents($arquivo->getPathname());
                foreach (self::PROIBIDOS as $proibido) {
                    $this->assertStringNotContainsString($proibido, $texto, $arquivo->getPathname());
                }
            }
        }
        $this->assertGreaterThan(20, $vistos, 'A trava não achou as telas.');
    }
}
