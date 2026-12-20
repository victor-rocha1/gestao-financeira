<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;

/**
 * Campo: os templates do FormHelper (config/formulario.php) dão o visual do Figma.
 */
class CampoTest extends TestCase
{
    /**
     * @param array<string, array<string>> $erros
     */
    private function campo(array $erros = []): string
    {
        $view = new AppView();
        $view->Form->create(['schema' => ['descricao' => ['type' => 'string']], 'errors' => $erros]);

        return $view->Form->control('descricao', ['label' => 'Descrição']);
    }

    public function testCampoNormal(): void
    {
        $html = $this->campo();

        $this->assertMatchesRegularExpression('/<div class="campo[^"]*"/', $html);
        $this->assertStringContainsString('class="campo__rotulo"', $html);
        $this->assertStringContainsString('Descrição', $html);
        $this->assertMatchesRegularExpression('/<div class="campo[^"]*">.*<input [^>]*name="descricao"/s', $html);
        $this->assertStringNotContainsString('campo--erro', $html);
    }

    public function testCampoComErro(): void
    {
        $html = $this->campo(['descricao' => ['Informe a descrição.']]);

        $this->assertStringContainsString('campo--erro', $html);
        $this->assertStringContainsString('class="campo__erro"', $html);
        $this->assertStringContainsString('Informe a descrição.', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
    }

    /**
     * Campo obrigatório sem JavaScript inline (oninvalid, oninput): a política de conteúdo
     * bloqueia. A mensagem do erro vem do servidor (HU-07).
     */
    public function testObrigatorioSemJavaScriptInline(): void
    {
        $view = new AppView();
        $view->Form->create([
            'schema' => ['nome' => ['type' => 'string']],
            'required' => ['nome' => 'Dê um nome para a conta.'],
        ]);

        $html = $view->Form->control('nome', ['label' => 'Nome']);

        $this->assertStringContainsString('required="required"', $html);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+=/', $html);
    }
}
