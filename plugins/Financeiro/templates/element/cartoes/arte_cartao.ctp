<?php
/**
 * Arte do cartão (HU-17): a imagem do cartão do banco. Banco sem imagem usa a arte neutra,
 * desenhada, com o nome, o chip e o símbolo de aproximação, sem bandeira. É decorativa: quem
 * chama mostra o nome em texto ao lado.
 *
 * Uso: <?= $this->element('Financeiro.cartoes/arte_cartao', ['banco' => 'inter', 'marca' => 'inter', 'tamanho' => 'pequena']) ?>
 *
 * @var \App\View\AppView $this
 * @var string|null $banco Valor de contas.banco (inter, bradesco) ou nulo.
 * @var string $marca Texto escrito no cartão sem imagem.
 * @var string $tamanho pequena (lista) ou grande (página do cartão).
 */
use Financeiro\Enum\Banco;

if (!in_array($tamanho, ['pequena', 'grande'], true)) {
    throw new InvalidArgumentException("Tamanho de arte desconhecido: $tamanho");
}
$cor = Banco::cor($banco);
$imagem = Banco::imagem($banco);
?>
<span class="arte-cartao arte-cartao--<?= $cor ?> arte-cartao--<?= $tamanho ?>" aria-hidden="true">
    <?php if ($imagem !== null) : ?>
    <img class="arte-cartao__imagem" src="<?= h($this->Url->webroot($imagem)) ?>" alt="" width="1000" height="630">
    <?php else : ?>
    <span class="arte-cartao__marca"><?= h(mb_strtolower($marca)) ?></span>
    <span class="arte-cartao__chip"></span>
    <span class="arte-cartao__aproximacao"><?= $this->element('icone', ['nome' => 'contactless-payment']) ?></span>
    <?php endif; ?>
</span>
