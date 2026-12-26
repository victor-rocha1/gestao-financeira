<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Tela Configurações (Figma: Co-configurac-o-es e Ce-configurac-o-es), comum aos dois perfis.
 * As preferências, as pessoas e os dados (HU-37) têm testes de tela em PreferenciasTest.
 */
class ConfiguracoesTest extends TestCase
{
    use LerHtmlTrait;

    private const BLOCO = "//section[contains(@class,'secao')]";

    private function tela(?AppView $view = null): string
    {
        return ($view ?? new AppView())->element('Financeiro.configuracoes/configuracoes', [
            'enderecoDoPerfil' => '/pessoal',
            'preferencias' => ['tema' => 'claro', 'valores_ocultos' => false, 'dias_aviso_vencimento' => 3],
            'livreAte' => 'quinto_dia_util',
            'prazoDoLivre' => true,
            'pessoas' => [],
            'abertura' => ['titulo' => 'Abertura', 'descricao' => 'Concluída', 'url' => '/pessoal/abertura'],
            'categorias' => ['gastos' => 10, 'comSubcategorias' => true],
            'copia' => ['configurada' => true, 'ultima' => null],
        ]);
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

    public function testSemPessoasDizQueNinguemGuarda(): void
    {
        $this->assertSame(
            ['Ninguém guarda dinheiro nas suas contas.'],
            $this->textos($this->tela(), self::BLOCO . "[.//h2[.='Pessoas']]//p"),
        );
    }

    /**
     * Cada interruptor é um formulário por POST que envia só o campo dele, com o contrário de agora.
     */
    public function testInterruptorEnviaAEscolhaContraria(): void
    {
        $html = $this->tela();
        foreach (['valores_ocultos' => ['1'], 'tema' => ['escuro', 'sistema'], 'dias_aviso_vencimento' => ['']] as $campo => $valores) {
            $enviados = array_map(
                fn($no): string => $no->getAttribute('value'),
                $this->nos($html, "//form[@method='post'][@action='/pessoal/configuracoes/preferencias']/input[@name='$campo']"),
            );
            $this->assertSame($valores, $enviados, $campo);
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
