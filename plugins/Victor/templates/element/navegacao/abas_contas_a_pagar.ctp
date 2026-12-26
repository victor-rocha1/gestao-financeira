<?php
/**
 * Abas de Contas a pagar (HU-34; Figma: Co-contas-a-pagar e Co-recorrentes): o mês e as recorrentes.
 *
 * @var \App\View\AppView $this
 * @var bool $nasRecorrentes Se a aba aberta é a das recorrentes.
 */
$abas = [
    ['rotulo' => 'A pagar', 'url' => '/pessoal/contas-a-pagar', 'atual' => !$nasRecorrentes],
    ['rotulo' => 'Recorrentes', 'url' => '/pessoal/contas-a-pagar/recorrentes', 'atual' => $nasRecorrentes],
];
?>
<nav class="abas abas--relatorios" aria-label="Contas a pagar">
    <?php foreach ($abas as $aba) : ?>
        <a class="abas__aba" href="<?= h($aba['url']) ?>"<?= $aba['atual'] ? ' aria-current="page"' : '' ?>><span class="abas__rotulo"><?= h($aba['rotulo']) ?></span></a>
    <?php endforeach; ?>
</nav>
