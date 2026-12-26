<?php
/**
 * Formulário de cartão de crédito (HU-15): o desenho é do Financeiro.formulario_cartao.
 *
 * @var \App\View\AppView $this
 */
?>
<?= $this->element('Financeiro.formularios/formulario_cartao', ['lista' => '/pessoal/cartoes', 'comMeta' => true]) ?>
