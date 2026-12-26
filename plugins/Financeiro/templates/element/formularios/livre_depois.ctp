<?php
/**
 * "Livre depois de salvar" no Lançar, nos dois perfis (HU-33 e HU-35; Figma: Co-vr-lanc-ar-entrada,
 * Co-vr-lanc-ar-retirada e Co-lanc-ar-despesa). O de depois, quem calcula ao digitar é o Alpine
 * `livreDepois` (a compra parcelada no cartão tira só a primeira parcela, a da fatura em curso);
 * sem JavaScript, só o "Agora são". Com os valores ocultos (HU-37), não aparece.
 *
 * @var \App\View\AppView $this
 * @var string $rotulo Como "Livre depois de salvar" ou "Livre na empresa depois de salvar".
 * @var int $livre O livre de agora, em centavos.
 * @var bool $valoresOcultos
 * @var int $sinal 1 quando o valor entra (entrada, aporte); -1 quando sai (gasto, retirada).
 */
use App\Apoio\Formatador;

if (!empty($valoresOcultos)) {
    return;
}
?>
<div class="livre-depois" x-data="livreDepois" data-livre="<?= h((string)$livre) ?>" data-sinal="<?= h((string)$sinal) ?>" aria-live="polite">
    <p class="livre-depois__rotulo"><?= h($rotulo) ?></p>
    <p class="livre-depois__valor" data-depois hidden></p>
    <p class="livre-depois__agora">Agora são <?= h(($livre < 0 ? '− ' : '') . Formatador::formatarMoeda(abs($livre))) ?></p>
</div>
