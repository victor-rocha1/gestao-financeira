<?php
/**
 * Uma movimentação na lista (HU-11; Figma: linha de Movimentações): o ícone na cor da
 * categoria, o título e o detalhe, a conta (some no celular) e o valor com o sinal.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $item Um item do ListaDeMovimentacoes: titulo, detalhe, conta,
 *   valor (centavos, com o sinal), neutro, marca (de quem é o dinheiro), icone e cor.
 */
use App\Apoio\Formatador;

$valor = $item['valor'];
$texto = Formatador::formatarMoeda(abs($valor));
$classe = 'movimentacao__valor';
if (!$item['neutro'] && $valor > 0) {
    $texto = '+ ' . $texto;
    $classe .= ' movimentacao__valor--entrada';
} elseif (!$item['neutro'] && $valor < 0) {
    $texto = '− ' . $texto;
}
?>
<li class="movimentacao">
    <span class="linha__icone linha__icone--<?= h($item['cor']) ?>"><?= $this->element('icone', ['nome' => $item['icone'], 'preenchido' => true]) ?></span>
    <span class="movimentacao__texto">
        <span class="movimentacao__titulo"><?= h($item['titulo']) ?></span>
        <span class="movimentacao__detalhe"><?= h($item['detalhe']) ?></span>
    </span>
    <span class="movimentacao__conta"><?= h($item['conta']) ?></span>
    <span class="movimentacao__fim">
        <span class="<?= $classe ?>"><?= h($texto) ?></span>
        <?php if ($item['marca'] !== null) : ?>
            <span class="movimentacao__marca">De <?= h($item['marca']) ?></span>
        <?php endif; ?>
    </span>
</li>
