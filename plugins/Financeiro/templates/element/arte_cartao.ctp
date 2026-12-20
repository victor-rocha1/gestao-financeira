<?php
/**
 * Arte do cartão (HU-17; Figma: Co-carto-es e Co-carta-o-inter): o cartão desenhado com as
 * cores do banco, o nome do banco, o chip, o símbolo de aproximação e a bandeira. Banco sem
 * arte própria usa a cor principal. É decorativa: quem chama mostra o nome em texto ao lado.
 *
 * Uso: <?= $this->element('Financeiro.arte_cartao', ['banco' => 'inter', 'marca' => 'inter', 'tamanho' => 'pequena']) ?>
 *
 * @var \App\View\AppView $this
 * @var string|null $banco Valor de contas.banco (inter, bradesco) ou nulo.
 * @var string $marca Texto escrito no cartão.
 * @var string $tamanho pequena (lista) ou grande (página do cartão).
 */
use Financeiro\Enum\Banco;

if (!in_array($tamanho, ['pequena', 'grande'], true)) {
    throw new InvalidArgumentException("Tamanho de arte desconhecido: $tamanho");
}
$cor = Banco::cor($banco);
?>
<span class="arte-cartao arte-cartao--<?= $cor ?> arte-cartao--<?= $tamanho ?>" aria-hidden="true">
    <span class="arte-cartao__marca"><?= h(mb_strtolower($marca)) ?></span>
    <span class="arte-cartao__chip"></span>
    <span class="arte-cartao__aproximacao"><?= $this->element('icone', ['nome' => 'contactless-payment']) ?></span>
    <span class="arte-cartao__bandeira"><span></span><span></span></span>
</span>
