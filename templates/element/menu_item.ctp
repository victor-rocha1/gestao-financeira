<?php
/**
 * Item do menu (Figma: Menu/Item e Menu/Item ativo).
 *
 * @var \App\View\AppView $this
 * @var string $texto
 * @var string $icone Nome do ícone Phosphor
 * @var array|string $url
 * @var bool $ativo Seção aberta
 *
 * O data-texto é a dica que aparece ao passar o mouse na faixa do tablet, onde o texto
 * some da vista (continua sendo o nome do link para o leitor de tela).
 */
$ativo = !empty($ativo);
?>
<a class="menu-item<?= $ativo ? ' menu-item--ativo' : '' ?>" href="<?= h($this->Url->build($url)) ?>" data-texto="<?= h($texto) ?>"<?= $ativo ? ' aria-current="page"' : '' ?>>
    <?= $this->element('icone', ['nome' => $icone, 'preenchido' => $ativo]) ?>
    <span class="menu-item__texto"><?= h($texto) ?></span>
</a>
