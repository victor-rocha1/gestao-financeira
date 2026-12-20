<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\TestSuite\TestCase;

/**
 * Movimento (HT-09): trocas de tela e componentes suaves, num lugar só.
 *
 * - Durações e curvas são variáveis `--movimento-*` (movimento.css). Nenhum transition ou
 *   animation com tempo escrito direto, para o sistema inteiro ter o mesmo ritmo.
 * - A troca de tela (View Transitions) e o scroll suave só ligam sem "reduzir movimento".
 * - Com "reduzir movimento" ligado no aparelho, tudo fica parado (Design: "respeita a
 *   preferência de movimento reduzido").
 */
class MovimentoTest extends TestCase
{
    private const MOVIMENTO = ROOT . '/resources/css/movimento.css';

    /**
     * Blocos `@media (...) { ... }` cuja condição contém o texto pedido.
     *
     * @return list<string>
     */
    private function blocos(string $css, string $condicao): array
    {
        $blocos = [];
        $posicao = 0;
        while (($inicio = strpos($css, $condicao, $posicao)) !== false) {
            $abre = strpos($css, '{', $inicio);
            $nivel = 0;
            for ($i = $abre, $tamanho = strlen($css); $i < $tamanho; $i++) {
                $nivel += $css[$i] === '{' ? 1 : ($css[$i] === '}' ? -1 : 0);
                if ($nivel === 0) {
                    $blocos[] = substr($css, $abre, $i - $abre + 1);
                    break;
                }
            }
            $posicao = $abre + 1;
        }

        return $blocos;
    }

    private function semComentarios(string $css): string
    {
        return (string)preg_replace('#/\*.*?\*/#s', '', $css);
    }

    public function testMovimentoEntraNoCss(): void
    {
        $this->assertFileExists(self::MOVIMENTO);
        $this->assertStringContainsString("@import './movimento.css'", (string)file_get_contents(ROOT . '/resources/css/app.css'));
        $css = (string)file_get_contents(self::MOVIMENTO);
        foreach (['--movimento-rapido', '--movimento-medio', '--movimento-entrada', '--movimento-saida'] as $variavel) {
            $this->assertStringContainsString($variavel . ':', $css);
        }
    }

    public function testTempoSoPorVariavel(): void
    {
        $errados = [];
        foreach (glob(ROOT . '/resources/css/*.css') ?: [] as $arquivo) {
            $css = $this->semComentarios((string)file_get_contents($arquivo));
            // O bloco de "reduzir movimento" zera os tempos de propósito.
            $css = str_replace($this->blocos($css, '(prefers-reduced-motion: reduce)'), '', $css);
            preg_match_all('/(?<![\w-])(transition|animation)(-duration|-delay)?\s*:([^;]+);/', $css, $achados, PREG_SET_ORDER);
            foreach ($achados as $achado) {
                if (preg_match('/(?<![\w.-])\d*\.?\d+m?s\b/', $achado[3])) {
                    $errados[] = basename($arquivo) . ': ' . trim($achado[0]);
                }
            }
        }

        $this->assertSame([], $errados, 'Use var(--movimento-*) em vez de tempo escrito direto.');
    }

    public function testTrocaDeTelaESoComMovimentoLigado(): void
    {
        $css = $this->semComentarios((string)file_get_contents(self::MOVIMENTO));
        $ligado = implode("\n", $this->blocos($css, '(prefers-reduced-motion: no-preference)'));

        $this->assertMatchesRegularExpression('/@view-transition\s*\{\s*navigation:\s*auto;?\s*\}/', $ligado);
        $this->assertStringContainsString('scroll-behavior: smooth', $ligado);
        $this->assertSame(1, substr_count($css, '@view-transition'), 'A troca de tela só pode ligar dentro do no-preference.');
        $this->assertSame(1, substr_count($css, 'scroll-behavior: smooth'));
    }

    public function testMenuEBarraFicamParadosNaTrocaDeTela(): void
    {
        $css = $this->semComentarios((string)file_get_contents(self::MOVIMENTO));
        foreach (['.menu-lateral', '.barra-inferior', '.gaveta'] as $classe) {
            $this->assertMatchesRegularExpression('/' . preg_quote($classe, '/') . '\s*\{[^}]*view-transition-name:/', $css, $classe);
        }
    }

    public function testReduzirMovimentoParaTudo(): void
    {
        $css = $this->semComentarios((string)file_get_contents(self::MOVIMENTO));
        $reduzido = implode("\n", $this->blocos($css, '(prefers-reduced-motion: reduce)'));

        $this->assertStringContainsString('*::before', $reduzido);
        $this->assertMatchesRegularExpression('/animation-duration:\s*0\.01ms\s*!important/', $reduzido);
        $this->assertMatchesRegularExpression('/transition-duration:\s*0\.01ms\s*!important/', $reduzido);
        $this->assertStringContainsString('::view-transition-group(*)', $reduzido);
    }
}
