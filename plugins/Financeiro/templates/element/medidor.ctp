<?php
/**
 * Medidor (HU-28; Figma: "Medidor" em Orçamento e Relatórios): a trilha cinza e o valor
 * proporcional ao total, com os cantos redondos. Passou do total: cheio. SVG sem viewBox (as
 * larguras em porcentagem não deformam os cantos) e sem estilo inline. É decorativo: quem
 * chama mostra os valores em texto.
 *
 * @var \App\View\AppView $this
 * @var int $valor Centavos.
 * @var int $total Centavos. Zero ou negativo: só a trilha.
 * @var string $cor Uma faixa do orçamento (tranquilo, atencao, critico) ou a cor da categoria.
 * @var string $tamanho normal (8 px) ou grande (14 px, o total do orçamento).
 */
use Financeiro\Enum\CorCategoria;
use Financeiro\Enum\FaixaDoOrcamento;

$cores = array_merge(
    array_map(fn(FaixaDoOrcamento $faixa): string => $faixa->value, FaixaDoOrcamento::cases()),
    array_map(fn(CorCategoria $cor): string => $cor->value, CorCategoria::cases()),
);
if (!in_array($cor, $cores, true) || !in_array($tamanho, ['normal', 'grande'], true)) {
    throw new InvalidArgumentException('Cor ou tamanho de medidor desconhecido.');
}
// Em centésimos de ponto percentual, sem float.
$parte = $total > 0 && $valor > 0 ? min(10000, intdiv($valor * 10000, $total)) : 0;
$largura = rtrim(rtrim(sprintf('%d.%02d', intdiv($parte, 100), $parte % 100), '0'), '.') . '%';
?>
<svg class="medidor medidor--<?= $tamanho ?>" width="100%" aria-hidden="true" focusable="false"><rect class="medidor__trilho" width="100%" height="100%"/><?php if ($parte > 0) : ?><rect class="medidor__valor medidor__valor--<?= $cor ?>" width="<?= $largura ?>" height="100%"/><?php endif; ?></svg>
