<?php
/**
 * Resumo de valores lado a lado (Figma: "Resumo" em Contas bancárias): o rótulo e o valor
 * embaixo. No celular, em duas colunas.
 *
 * @var \App\View\AppView $this
 * @var list<array{rotulo: string, valor: string, cor?: string, chave?: string, previsto?: bool}> $itens Valor já formatado. Cor:
 *   texto (padrão), mae, principal, sucesso (o que rendeu, HU-22) ou, com as cores da lista de
 *   Movimentações, entrada, saida e aplicacao (o investido). Chave: a cor da parte na barra dividida
 *   ao lado (com `previsto`, a mais clara).
 */
?>
<dl class="resumo">
    <?php foreach ($itens as $item) : ?>
        <?php
        $cor = $item['cor'] ?? 'texto';
        if (!in_array($cor, ['texto', 'mae', 'principal', 'sucesso', 'entrada', 'saida', 'aplicacao'], true)) {
            throw new InvalidArgumentException("Cor de resumo desconhecida: $cor");
        }
        ?>
    <div class="resumo__item">
        <dt class="resumo__rotulo"><?php if (isset($item['chave'])) : ?><span class="chave chave--<?= h($item['chave']) ?><?= empty($item['previsto']) ? '' : ' chave--previsto' ?>" aria-hidden="true"></span><?php endif; ?><?= h($item['rotulo']) ?></dt>
        <dd class="resumo__valor <?= in_array($cor, ['entrada', 'saida', 'aplicacao'], true) ? 'valor' : 'resumo__valor' ?>--<?= $cor ?>"><?= h($item['valor']) ?></dd>
    </div>
    <?php endforeach; ?>
</dl>
