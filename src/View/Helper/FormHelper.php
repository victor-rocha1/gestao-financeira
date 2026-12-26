<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\Form\Form;
use Cake\View\Helper\FormHelper as FormHelperDoCake;

/**
 * Todo formulário do sistema vai por POST. O do CakePHP manda PUT (campo `_method`) quando a
 * entidade já existe, e as telas só gravam o que chega por POST: a edição recarregava a página
 * sem salvar nem avisar.
 */
class FormHelper extends FormHelperDoCake
{
    /**
     * @inheritDoc
     */
    public function create(mixed $context = null, array $options = []): string
    {
        return parent::create($context, $options + ['type' => 'post']);
    }

    /**
     * A primeira mensagem de erro do campo, para os campos que a tela desenha sem o control().
     */
    public function primeiroErro(Form $form, string $campo): ?string
    {
        $erros = $form->getErrors()[$campo] ?? [];

        return $erros === [] ? null : (string)current($erros);
    }
}
