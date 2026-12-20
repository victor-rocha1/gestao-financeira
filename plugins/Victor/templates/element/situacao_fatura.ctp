<?php
/**
 * Selo da situação de uma fatura (HU-17; Figma: Paga, Fechada, Aberta, Futura).
 *
 * @var \App\View\AppView $this
 * @var string $situacao Uma das chaves de FaturasDoCartao::SITUACOES.
 */
use Financeiro\Service\FaturasDoCartao;

if (!isset(FaturasDoCartao::SITUACOES[$situacao])) {
    throw new InvalidArgumentException("Situação de fatura desconhecida: $situacao");
}
?>
<span class="situacao situacao--<?= $situacao ?>"><?= h(FaturasDoCartao::rotulo($situacao)) ?></span>
