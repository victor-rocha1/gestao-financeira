<?php
/**
 * Abas do Lançar da empresa (HU-33; Figma: Co-vr-lanc-ar-gasto, Co-vr-lanc-ar-entrada e
 * Co-vr-lanc-ar-retirada). Uma aba por endereço: funciona sem JavaScript.
 *
 * @var \App\View\AppView $this
 * @var string $aba gasto, entrada ou retirada.
 * @var string $voltar Para onde volta depois de salvar.
 */
$abas = [
    'gasto' => ['Gasto', '/vr/lancar'],
    'entrada' => ['Entrada', '/vr/lancar/entrada'],
    'retirada' => ['Retirada', '/vr/lancar/retirada'],
];
?>
<nav class="abas" aria-label="O que lançar">
    <?php foreach ($abas as $chave => [$rotulo, $url]) : ?>
        <a class="abas__aba" href="<?= h($this->Url->build($url, ['?' => ['voltar' => $voltar]])) ?>"<?= $chave === $aba ? ' aria-current="page"' : '' ?>><span class="abas__rotulo"><?= h($rotulo) ?></span></a>
    <?php endforeach; ?>
</nav>
