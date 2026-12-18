<?php
/**
 * Início do perfil da empresa. O resumo do mês entra na etapa 9; o título e o menu vêm do layout `perfil`.
 *
 * @var \App\View\AppView $this
 */
?>
<?= $this->element('estado_vazio', [
    'titulo' => 'Nada lançado ainda',
    'texto' => 'O resumo do mês aparece aqui depois do primeiro lançamento.',
]) ?>
