<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Modal: <dialog> nativo (Esc e foco do navegador), com variação em vidro.
 */
class ModalTest extends TestCase
{
    /**
     * @param array<string, mixed> $dados
     */
    private function modal(array $dados = []): string
    {
        return (new AppView())->element('modal', $dados + ['id' => 'perfil', 'titulo' => 'Qual perfil abrir?', 'conteudo' => '<p>corpo</p>']);
    }

    public function testGeraODialogComTitulo(): void
    {
        $html = $this->modal(['titulo' => 'Qual <perfil>?']);

        $this->assertStringContainsString('<dialog id="perfil"', $html);
        $this->assertStringContainsString('aria-labelledby="perfil-titulo"', $html);
        $this->assertStringContainsString('id="perfil-titulo"', $html);
        $this->assertStringContainsString('Qual &lt;perfil&gt;?', $html);
        $this->assertStringContainsString('<p>corpo</p>', $html);
    }

    public function testTemBotaoFecharAcessivel(): void
    {
        $html = $this->modal();

        $this->assertStringContainsString('aria-label="Fechar"', $html);
        $this->assertStringContainsString('ph-x', $html);
    }

    public function testVariacaoVidro(): void
    {
        $this->assertMatchesRegularExpression('/class="modal modal--vidro vidro"/', $this->modal(['vidro' => true]));
        $this->assertStringNotContainsString('vidro', $this->modal());
    }

    public function testOVidroEstaNumArquivoSo(): void
    {
        $com = [];
        foreach ([ROOT . DS . 'resources', ROOT . DS . 'templates'] as $pasta) {
            $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($arquivos as $arquivo) {
                if (str_contains((string)file_get_contents($arquivo->getPathname()), 'backdrop-filter')) {
                    $com[] = str_replace(DS, '/', substr($arquivo->getPathname(), strlen(ROOT) + 1));
                }
            }
        }

        $this->assertSame(['resources/css/vidro.css'], $com);
    }

    /**
     * O clique "fora" fecha o modal quando o alvo é o próprio <dialog>. Sem padding
     * no <dialog> e com o respiro numa caixa interna, só o fundo tem esse alvo.
     */
    public function testCliqueNaBordaInternaNaoFecha(): void
    {
        $html = $this->modal();
        $css = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'componentes.css');

        $this->assertMatchesRegularExpression('/<dialog[^>]*>\s*<div class="modal__caixa">\s*<div class="modal__topo">/', $html);
        $this->assertMatchesRegularExpression('/\.modal\s*\{[^}]*padding:\s*0;/', $css);
        $this->assertMatchesRegularExpression('/\.modal__caixa\s*\{[^}]*padding:\s*24px;/', $css);
    }

    /**
     * O <dialog> se centraliza pela margem automática do navegador, que o reset do
     * Tailwind zera (margin: 0 em tudo). Sem devolver a margem, o modal abre no canto.
     */
    public function testCentralizadoNaTela(): void
    {
        $css = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'componentes.css');

        $this->assertMatchesRegularExpression('/\.modal\s*\{[^}]*margin:\s*auto;/', $css);
    }

    private function alpine(): string
    {
        return (string)file_get_contents(ROOT . DS . 'resources' . DS . 'js' . DS . 'componentes' . DS . 'modal.js');
    }

    /**
     * Um link que abre o modal (a bolinha do perfil) continua sendo link: com Ctrl, Cmd ou
     * Shift o navegador abre o endereço, sem popup. Só o clique simples é segurado.
     */
    public function testCliqueComCtrlSegueOLink(): void
    {
        $abrir = $this->alpine();

        $this->assertMatchesRegularExpression('/abrir\(evento\)\s*\{/', $abrir);
        foreach (['ctrlKey', 'metaKey', 'shiftKey'] as $tecla) {
            $this->assertStringContainsString("evento.$tecla", $abrir);
        }
        $this->assertStringContainsString('evento?.preventDefault()', $abrir);
    }

    /**
     * Ao sair da página, o modal fecha: o Voltar do navegador pode trazer a página do
     * cache com o popup ainda aberto.
     */
    public function testFechaAoSairDaPagina(): void
    {
        $this->assertMatchesRegularExpression("/aoSair = \(\) => dialogo\.close\(\);\s*window\.addEventListener\('pagehide', this\.aoSair\)/", $this->alpine());
    }
}
