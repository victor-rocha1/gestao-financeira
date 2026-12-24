<?php
/**
 * Uma movimentação na lista (HU-11; Figma: linha de Movimentações): o ícone na cor da
 * categoria, o título e o detalhe, a conta (some no celular) e o valor com o sinal.
 * O que entra fica verde, o que sai, vermelho, e a aplicação, amarela; o neutro (transferência,
 * resgate, pagar a fatura) não tem sinal nem cor.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $item Um item do ListaDeMovimentacoes: titulo, detalhe, conta,
 *   valor (centavos, com o sinal), neutro, marca (de quem é o dinheiro), icone e cor;
 *   e aplicacao, quando o dinheiro foi para um investimento.
 * @var string|null $url Com url, a linha é um link (o detalhe, HU-12).
 */
use App\Apoio\Formatador;

$valor = $item['valor'];
$texto = Formatador::formatarMoeda(abs($valor));
$cor = null;
if (!$item['neutro'] && $valor !== 0) {
    $texto = ($valor > 0 ? '+ ' : '− ') . $texto;
    $cor = $valor > 0 ? 'entrada' : 'saida';
}
if (!empty($item['aplicacao'])) {
    $cor = 'aplicacao';
}
$classe = 'movimentacao__valor' . ($cor === null ? '' : " movimentacao__valor--$cor");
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
