<?php
/**
 * Item do menu (Figma: Menu/Item e Menu/Item ativo).
 *
 * @var \App\View\AppView $this
 * @var string $texto
 * @var string $icone Nome do ícone Phosphor
 * @var array|string $url
 * @var bool $ativo Seção aberta
 */
$ativo = !empty($ativo);
?>
<a class="menu-item<?= $ativo ? ' menu-item--ativo' : '' ?>" href="<?= h($this->Url->build($url)) ?>"<?= $ativo ? ' aria-current="page"' : '' ?>>
    <?= $this->element('icone', ['nome' => $icone, 'preenchido' => $ativo]) ?>
    <span><?= h($texto) ?></span>
</a>
