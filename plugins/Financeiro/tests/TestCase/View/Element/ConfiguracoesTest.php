<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Tela Configurações (Figma: Co-configurac-o-es e Ce-configurac-o-es), comum aos dois perfis.
 * Nesta etapa só a Segurança funciona (HU-05); os outros blocos esperam as histórias deles.
 */
class ConfiguracoesTest extends TestCase
{
    use LerHtmlTrait;

    private const BLOCO = "//section[contains(@class,'secao')]";

    private function tela(?AppView $view = null): string
    {
        return ($view ?? new AppView())->element('Financeiro.configuracoes');
    }

    private function seguranca(): string
    {
        return self::BLOCO . "[.//h2[.='Segurança']]";
    }

    public function testQuatroBlocosNaOrdemDoFigma(): void
    {
        $this->assertSame(
            ['Preferências', 'Pessoas', 'Dados', 'Segurança'],
            $this->textos($this->tela(), self::BLOCO . '/h2'),
        );
    }

    public function testBlocosFuturosSemItens(): void
    {
        foreach (['Preferências', 'Pessoas', 'Dados'] as $titulo) {
            $bloco = self::BLOCO . "[.//h2[.='$titulo']]";

            $this->assertSame(['Chega numa próxima etapa.'], $this->textos($this->tela(), $bloco . '//p'), $titulo);
            $this->assertCount(0, $this->nos($this->tela(), $bloco . '//a|' . $bloco . '//button|' . $bloco . '//form'), $titulo);
        }
    }

    public function testSegurancaTemContaGoogleSairESairDeTodos(): void
    {
        $html = $this->tela();

        $this->assertSame(
            ['Conta Google', 'Sair', 'Sair de todos os aparelhos'],
            $this->textos($html, $this->seguranca() . "//*[contains(@class,'linha__titulo')]"),
        );
        $this->assertSame(
            ['Só a sua conta pode entrar', 'Só neste aparelho', 'Pede o login de novo'],
            $this->textos($html, $this->seguranca() . "//*[contains(@class,'linha__descricao')]"),
        );
        // A conta Google só informa: não é link nem botão.
        $this->assertCount(1, $this->nos($html, $this->seguranca() . "//div[contains(@class,'linha')][.//*[.='Conta Google']]"));
    }

    public function testSairEnviaFormularioPorPost(): void
    {
        $formulario = $this->seguranca() . "//form[@method='post'][@action='/sair']";

        $this->assertCount(1, $this->nos($this->tela(), $formulario . "//button[@type='submit'][contains(@class,'linha')][.//*[.='Sair']]"));
    }

    /**
     * O element() junta as variáveis da tela com as passadas: uma tela que tenha `tipo`, `url`
     * ou `descricao` não pode mudar as linhas.
     */
    public function testVariaveisDaTelaNaoMudamAsLinhas(): void
    {
        $view = new AppView();
        $view->set(['tipo' => 'despesa', 'url' => '/outro', 'descricao' => 'Outra', 'cor' => 'rosa', 'atributos' => ['data-x' => '1'],
            'valor' => 'R$ 1,00', 'complemento' => '<a>x</a>', 'icone' => 'car']);

        $this->assertSame($this->tela(), $this->tela($view));
    }

    public function testSairDeTodosPedeConfirmacao(): void
    {
        $html = $this->tela();
        $linha = $this->nos($html, $this->seguranca() . "//button[@type='button'][contains(@class,'linha')]");

        $this->assertCount(1, $linha);
        $this->assertSame('dialog', $linha[0]->getAttribute('aria-haspopup'));
        $this->assertSame('modal', $linha[0]->getAttribute('x-data'));
        $this->assertSame('confirmar-sair-de-todos', $linha[0]->getAttribute('data-modal'));
        $this->assertSame('abrir', $linha[0]->getAttribute('x-on:click'));

        $dialogo = "//dialog[@id='confirmar-sair-de-todos']";
        $this->assertSame(['Sair de todos os aparelhos?'], $this->textos($html, $dialogo . '//h2'));
        $this->assertCount(1, $this->nos($html, $dialogo . "//form[@method='post'][@action='/sair-de-todos']//button[@type='submit'][contains(@class,'botao--perigo')][.='Sair de todos']"));
        // O foco abre no Cancelar: sair de todos não é o caminho de um Enter distraído.
        $cancelar = $this->nos($html, $dialogo . "//button[.='Cancelar']");
        $this->assertCount(1, $cancelar);
        $this->assertTrue($cancelar[0]->hasAttribute('autofocus'));
        $this->assertSame('fechar', $cancelar[0]->getAttribute('x-on:click'));
    }
}
