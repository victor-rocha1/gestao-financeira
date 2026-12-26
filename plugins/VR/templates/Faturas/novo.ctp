<?php
/**
 * Novo cartão da empresa (HU-33 F8): o mesmo formulário do Pessoal.
 *
 * @var \App\View\AppView $this
 */
?>
<?= $this->element('Financeiro.formularios/formulario_cartao', ['lista' => '/vr/faturas', 'comMeta' => false]) ?>
