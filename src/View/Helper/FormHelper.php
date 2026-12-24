<?php
declare(strict_types=1);

namespace App\View\Helper;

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
}
