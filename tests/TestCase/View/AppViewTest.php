<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\View\AppView;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Cake\View\Exception\MissingElementException;

/**
 * O AppView lê as telas em .ctp e ainda acha as páginas do próprio CakePHP, que são .php.
 */
class AppViewTest extends TestCase
{
    use IntegrationTestTrait;

    public function testLeElementoEmCtp(): void
    {
        $this->assertTrue((new AppView())->elementExists('botao'));
    }

    public function testAchaElementoDoCakephpEmPhp(): void
    {
        $this->assertTrue((new AppView())->elementExists('auto_table_warning'));
    }

    public function testElementoQueNaoExisteContinuaComErro(): void
    {
        $this->expectException(MissingElementException::class);

        (new AppView())->element('nao_existe');
    }

    /**
     * O element() do CakePHP entrega ao componente as variáveis da tela. O botão de uma tela com
     * `$url` viraria link, e a linha mostraria a descrição da página.
     */
    public function testComponenteNaoHerdaAsVariaveisDaTela(): void
    {
        $limpa = new AppView();
        $cheia = new AppView();
        $cheia->set([
            'url' => '/da-tela', 'icone' => 'house', 'imagem' => 'img/x.svg', 'variacao' => 'perigo', 'tipo' => 'submit',
            'desativado' => true, 'carregando' => true, 'atributos' => ['data-tela' => '1'], 'descricao' => 'Da tela',
            'complemento' => 'Da tela', 'valor' => 'Da tela', 'cor' => 'erro',
        ]);

        $componentes = [
            'botao' => ['texto' => 'Salvar'],
            'linha' => ['titulo' => 'Conta'],
            'secao' => ['id' => 'x', 'titulo' => 'Seção', 'conteudo' => 'Texto'],
        ];
        foreach ($componentes as $componente => $dados) {
            $this->assertSame($limpa->element($componente, $dados), $cheia->element($componente, $dados), $componente);
        }
        $this->assertStringContainsString('href="/daqui"', $cheia->element('botao', ['texto' => 'Abrir', 'url' => '/daqui']));
    }

    public function testPaginaDeErroDoDebugAbre(): void
    {
        Configure::write('debug', true);

        $this->get('/endereco-que-nao-existe');

        $this->assertResponseCode(404);
        $this->assertResponseContains('Missing Route');
    }

    public function testLinkDaLinhaGuardaTodosOsFiltros(): void
    {
        $html = (new AppView())->element('linha', ['titulo' => 'Compras', 'url' => '/pessoal/movimentacoes?categoria=5&periodo=2027-03']);

        $this->assertStringContainsString('href="/pessoal/movimentacoes?categoria=5&amp;periodo=2027-03"', $html);
    }
}
