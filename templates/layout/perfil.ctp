<?php
/**
 * Telas dos perfis (HU-04): o menu do plugin aberto e a página com o título no topo.
 * Estende o layout base (cabeça, CSS, JavaScript e tema do perfil).
 *
 * O controller passa `titulo` (nome da tela) e `secao` (item aceso no menu).
 * O menu de cada plugin está no element `menu` dele, achado pelo nome do plugin.
 *
 * @var \App\View\AppView $this
 */
$this->extend('default');
?>
<?= $this->element($this->getPlugin() . '.menu', ['secao' => (string)$this->get('secao')]) ?>
<main class="pagina">
    <header class="topo">
        <h1 class="topo__titulo"><?= h($this->get('titulo')) ?></h1>
        <?= $this->fetch('topo') ?>
    </header>
    <?= $this->fetch('content') ?>
</main>
