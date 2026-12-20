<?php
/**
 * Uma movimentação na lista (HU-11; Figma: linha de Movimentações): o ícone na cor da
 * categoria, o título e o detalhe, a conta (some no celular) e o valor com o sinal.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $item Um item do ListaDeMovimentacoes: titulo, detalhe, conta,
 *   valor (centavos, com o sinal), neutro, marca (de quem é o dinheiro), icone e cor.
 * @var string|null $url Com url, a linha é um link (o detalhe, HU-12).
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
<?php ob_start(); ?>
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
<?php
$conteudo = (string)ob_get_clean();
?>
<li class="movimentacoes__item">
    <?php if (!empty($url)) : ?>
        <a class="movimentacao movimentacao--link" href="<?= h($this->Url->build($url)) ?>"><?= $conteudo ?></a>
    <?php else : ?>
        <div class="movimentacao"><?= $conteudo ?></div>
    <?php endif; ?>
</li>
