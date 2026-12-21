<?php
/**
 * Resumo de valores lado a lado (Figma: "Resumo" em Contas bancárias): o rótulo e o valor
 * embaixo. No celular, em duas colunas.
 *
 * @var \App\View\AppView $this
 * @var list<array{rotulo: string, valor: string, cor?: string}> $itens Valor já formatado. Cor:
 *   texto (padrão), mae, principal ou sucesso (o que rendeu, HU-22).
 */
?>
<dl class="resumo">
    <?php foreach ($itens as $item) : ?>
        <?php
        $cor = $item['cor'] ?? 'texto';
        if (!in_array($cor, ['texto', 'mae', 'principal', 'sucesso'], true)) {
            throw new InvalidArgumentException("Cor de resumo desconhecida: $cor");
        }
        ?>
    <div class="resumo__item">
        <dt class="resumo__rotulo"><?= h($item['rotulo']) ?></dt>
        <dd class="resumo__valor resumo__valor--<?= $cor ?>"><?= h($item['valor']) ?></dd>
    </div>
    <?php endforeach; ?>
</dl>
