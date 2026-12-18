<?php
/**
 * Início do perfil da empresa. Por enquanto só o estado vazio; o menu entra na HU-04.
 *
 * @var \App\View\AppView $this
 */
use Cake\Core\Configure;
?>
<main class="mx-auto max-w-[1200px] px-4 py-8 md:px-8">
    <p class="text-[14px]/[20px] text-texto-secundario"><?= h(Configure::read('identidade.empresa.nome')) ?></p>
    <h1 class="mb-6 text-[28px]/[34px] font-bold tracking-[-0.01em]">Início</h1>
    <?= $this->element('estado_vazio', [
        'titulo' => 'Nada lançado ainda',
        'texto' => 'O resumo do mês aparece aqui depois do primeiro lançamento.',
    ]) ?>
</main>
