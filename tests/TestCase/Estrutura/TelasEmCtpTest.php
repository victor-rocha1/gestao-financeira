<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\TestSuite\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * As telas do sistema são .ctp (escolha do Victor). O AppView lê .ctp primeiro.
 */
class TelasEmCtpTest extends TestCase
{
    /**
     * @return array<string> Extensão de cada arquivo das pastas templates do app e dos plugins
     */
    private function extensoes(): array
    {
        $pastas = array_merge([ROOT . DS . 'templates'], glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'templates') ?: []);
        $extensoes = [];
        foreach ($pastas as $pasta) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS)) as $arquivo) {
                if ($arquivo->getFilename() !== '.gitkeep') {
                    $extensoes[$arquivo->getPathname()] = $arquivo->getExtension();
                }
            }
        }

        return $extensoes;
    }

    public function testTodaTelaEhCtp(): void
    {
        $extensoes = $this->extensoes();

        $this->assertNotEmpty($extensoes);
        $this->assertSame([], array_keys(array_filter($extensoes, fn(string $extensao): bool => $extensao !== 'ctp')));
    }

    /**
     * O Url->build() já devolve o endereço escapado. Com h() por cima, `&periodo=` vira
     * `&amp;periodo=` no link e a tela seguinte perde o filtro.
     */
    public function testEnderecoNaoEhEscapadoDuasVezes(): void
    {
        $dobrados = array_filter(
            array_keys($this->extensoes()),
            fn(string $tela): bool => str_contains((string)file_get_contents($tela), 'h($this->Url->build('),
        );

        $this->assertSame([], array_values($dobrados));
    }
}
