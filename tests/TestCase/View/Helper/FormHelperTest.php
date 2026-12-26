<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Helper;

use App\View\AppView;
use App\View\Helper\FormHelper;
use Cake\Form\Form;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;

/**
 * O formulário de uma entidade que já existe também vai por POST, sem o `_method` PUT.
 */
class FormHelperTest extends TestCase
{
    public function testEdicaoVaiPorPost(): void
    {
        $view = new AppView(new ServerRequest(['url' => '/pessoal/exemplo/1/editar']));
        $this->assertInstanceOf(FormHelper::class, $view->Form);
        foreach ([null, new Entity(['id' => 1], ['markNew' => false, 'source' => 'Financeiro.Categorias']), new Entity([], ['markNew' => true, 'source' => 'Financeiro.Categorias'])] as $contexto) {
            $html = $view->Form->create($contexto, ['url' => '/pessoal/exemplo/1/editar']) . $view->Form->end();

            $this->assertStringContainsString('method="post"', $html);
            $this->assertStringNotContainsString('_method', $html);
        }
    }

    public function testPrimeiroErroDoCampo(): void
    {
        $form = new Form();
        $form->setErrors(['valor' => ['vazio' => 'Diga o valor.', 'outro' => 'Outro.']]);
        $view = new AppView();

        $this->assertSame('Diga o valor.', $view->Form->primeiroErro($form, 'valor'));
        $this->assertNull($view->Form->primeiroErro($form, 'data'));
    }
}
