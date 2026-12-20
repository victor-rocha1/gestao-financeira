<?php
/**
 * Abas de Cartões (HU-17; Figma: Co-carto-es e Co-fatura-inter): a lista e a fatura de cada
 * cartão ativo. Com um cartão só, a aba da fatura diz só "Fatura" no celular.
 *
 * @var \App\View\AppView $this
 * @var array<\Financeiro\Model\Entity\Cartao> $cartoes Os cartões ativos.
 * @var int|null $atual Id do cartão da fatura aberta; nulo na lista.
 * @var string $mes A fatura que a aba abre (AAAA-MM).
 */
$abas = [['rotulo' => 'Cartões', 'url' => '/pessoal/cartoes', 'atual' => $atual === null, 'curto' => null]];
foreach ($cartoes as $cartao) {
    $abas[] = [
        'rotulo' => 'Fatura ' . $cartao->conta?->nome,
        'url' => "/pessoal/cartoes/{$cartao->id}/faturas/$mes",
        'atual' => $cartao->id === $atual,
        'curto' => count($cartoes) === 1 ? 'Fatura' : null,
    ];
}
?>
<nav class="abas abas--compactas" aria-label="Cartões e faturas">
    <?php foreach ($abas as $aba) : ?>
        <a class="abas__aba" href="<?= h($this->Url->build($aba['url'])) ?>" aria-label="<?= h($aba['rotulo']) ?>"<?= $aba['atual'] ? ' aria-current="page"' : '' ?>>
            <span class="abas__rotulo"><?= h($aba['rotulo']) ?></span>
            <?php if ($aba['curto'] !== null) : ?>
                <span class="abas__curto" aria-hidden="true"><?= h($aba['curto']) ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>
