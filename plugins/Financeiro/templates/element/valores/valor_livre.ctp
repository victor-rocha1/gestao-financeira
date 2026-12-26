<?php
/**
 * O número do dinheiro livre, no Início dos dois perfis (Figma: Co-dashboard, Co-vr-ini-cio):
 * grande, com o "R$" e os centavos menores. Negativo, o valor em vermelho e sem o sinal.
 *
 * @var \App\View\AppView $this
 * @var int $livre Em centavos.
 * @var bool $valoresOcultos
 */
use App\Apoio\Mascara;

$ocultos = !empty($valoresOcultos);
$numero = substr(Mascara::moeda(abs($livre), $ocultos), 3);
$virgula = $ocultos ? strlen($numero) : (int)strrpos($numero, ',');
?>
<p class="inicio__livre<?= $livre < 0 ? ' inicio__livre--negativo' : '' ?>"><span class="inicio__moeda">R$</span> <?= h(substr($numero, 0, $virgula)) ?><span class="inicio__centavos"><?= h(substr($numero, $virgula)) ?></span></p>
