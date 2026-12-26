<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\TestSuite\TestCase;

/**
 * Navegação suave: os cliques e os envios trocam só o conteúdo da tela, sem recarregar a página.
 * As regras do que ela pega estão em tests/js/navegacao.test.js (npm test); aqui, o que liga uma
 * coisa na outra.
 */
class NavegacaoSuaveTest extends TestCase
{
    private function ler(string $arquivo): string
    {
        return (string)file_get_contents(ROOT . '/' . $arquivo);
    }

    public function testLigaComOSistema(): void
    {
        $this->assertStringContainsString("import navegacao from './navegacao.js'", $this->ler('resources/js/app.js'));
        $this->assertStringContainsString('navegacao();', $this->ler('resources/js/app.js'));
    }

    public function testNenhumComponenteRecarregaAPagina(): void
    {
        $errados = [];
        foreach (glob(ROOT . '/resources/js/componentes/*.js') ?: [] as $arquivo) {
            if (preg_match('/location\.(assign|reload|replace|href\s*=)/', (string)file_get_contents($arquivo))) {
                $errados[] = basename($arquivo);
            }
        }

        $this->assertSame([], $errados, 'Use ir() de navegacao.js.');
    }

    public function testQuemEscutaAJanelaParaAoSair(): void
    {
        // A página não recarrega mais: sem isto, cada troca de tela deixaria um ouvinte para trás.
        foreach (glob(ROOT . '/resources/js/componentes/*.js') ?: [] as $arquivo) {
            $codigo = (string)file_get_contents($arquivo);
            $this->assertSame(
                substr_count($codigo, 'window.addEventListener('),
                substr_count($codigo, 'window.removeEventListener('),
                basename($arquivo),
            );
        }
    }

    public function testBaixarACopiaContinuaNoNavegador(): void
    {
        $this->assertMatchesRegularExpression(
            "#'/configuracoes/copia', 'data-recarregar' => #",
            $this->ler('plugins/Financeiro/templates/element/configuracoes/configuracoes.ctp'),
        );
    }
}
