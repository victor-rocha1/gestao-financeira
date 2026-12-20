<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\TestSuite\TestCase;

/**
 * Componentes do Alpine (ER-01): num método chamado por x-on, `this.$el` é o elemento do
 * evento (o botão clicado), não o componente. Procurar campos a partir dele falha em silêncio
 * (as categorias do Lançar não respondiam). Fora do init, use `this.$root`.
 */
class AlpineRaizTest extends TestCase
{
    /**
     * Tira o corpo do init(), o único lugar onde `this.$el` é a raiz do componente.
     */
    private function semInit(string $codigo): string
    {
        $inicio = strpos($codigo, 'init() {');
        if ($inicio === false) {
            return $codigo;
        }
        $nivel = 0;
        $tamanho = strlen($codigo);
        for ($i = strpos($codigo, '{', $inicio); $i < $tamanho; $i++) {
            $nivel += $codigo[$i] === '{' ? 1 : ($codigo[$i] === '}' ? -1 : 0);
            if ($nivel === 0) {
                return substr($codigo, 0, $inicio) . substr($codigo, $i + 1);
            }
        }

        return $codigo;
    }

    public function testForaDoInitUsaARaiz(): void
    {
        $arquivos = glob(ROOT . '/resources/js/componentes/*.js') ?: [];
        $this->assertNotEmpty($arquivos);

        $errados = [];
        foreach ($arquivos as $arquivo) {
            if (str_contains($this->semInit((string)file_get_contents($arquivo)), 'this.$el')) {
                $errados[] = basename($arquivo);
            }
        }

        $this->assertSame([], $errados, 'Use this.$root fora do init() nestes componentes.');
    }
}
