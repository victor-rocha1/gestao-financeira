<?php
/**
 * "Livre na empresa depois de salvar" no Lançar (HU-33; Figma: Co-vr-lanc-ar-entrada e
 * Co-vr-lanc-ar-retirada). O de depois, quem calcula ao digitar é o Alpine `livreDepois`; sem
 * JavaScript, só o "Agora são".
 *
 * @var \App\View\AppView $this
 * @var int $livre O livre no caixa de agora, em centavos.
 * @var int $sinal 1 quando o valor entra (entrada, aporte); -1 quando sai (gasto, retirada).
 */
use App\Apoio\Formatador;
use Cake\Core\Configure;
?>
<div class="livre-depois" x-data="livreDepois" data-livre="<?= h((string)$livre) ?>" data-sinal="<?= h((string)$sinal) ?>" aria-live="polite">
    <p class="livre-depois__rotulo">Livre na <?= h((string)Configure::read('identidade.empresa.nome')) ?> depois de salvar</p>
    <p class="livre-depois__valor" data-depois hidden></p>
    <p class="livre-depois__agora">Agora são <?= h(Formatador::formatarMoeda($livre)) ?></p>
</div>
