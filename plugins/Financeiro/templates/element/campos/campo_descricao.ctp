<?php
/**
 * Descrição de um lançamento. Vai dentro de um formulário aberto.
 *
 * Uso: <?= $this->element('Financeiro.campos/campo_descricao') ?>
 *
 * @var \App\View\AppView $this
 * @var string $rotulo "Descrição (opcional)" (padrão)
 * @var string|null $exemplo Texto apagado dentro do campo.
 */
echo $this->Form->control('descricao', [
    'label' => $rotulo,
    'maxlength' => 160,
    'autocomplete' => 'off',
    'required' => false,
] + ($exemplo === null ? [] : ['placeholder' => $exemplo]));
