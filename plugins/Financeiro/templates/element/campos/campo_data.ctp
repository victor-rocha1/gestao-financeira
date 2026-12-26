<?php
/**
 * Data de um lançamento: do começo do sistema até hoje. Vai dentro de um formulário aberto.
 *
 * Uso: <?= $this->element('Financeiro.campos/campo_data', ['hoje' => $hoje]) ?>
 *
 * @var \App\View\AppView $this
 * @var \Cake\I18n\Date $hoje
 * @var string $rotulo "Data" (padrão)
 */
use Cake\I18n\Date;
use Financeiro\Action\GravarLancamento;

echo $this->Form->control('data', [
    'type' => 'date',
    'label' => $rotulo,
    'max' => $hoje->format('Y-m-d'),
    'min' => (new Date(GravarLancamento::INICIO))->format('Y-m-d'),
    'required' => false,
]);
