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
 * @var int|null $previsto O que ainda vai entrar no valor, mais claro depois dele (o teto da categoria).
 * @var string $cor Uma faixa do orçamento (tranquilo, atencao, critico), a cor da categoria ou investimento (amarelo).
 * @var string $tamanho normal (8 px) ou grande (14 px, o total do orçamento).
 */
use Financeiro\Enum\CorCategoria;
use Financeiro\Enum\FaixaDoOrcamento;

$cores = array_merge(
    array_map(fn(FaixaDoOrcamento $faixa): string => $faixa->value, FaixaDoOrcamento::cases()),
    array_map(fn(CorCategoria $cor): string => $cor->value, CorCategoria::cases()),
    ['investimento'],
);
if (!in_array($cor, $cores, true) || !in_array($tamanho, ['normal', 'grande'], true)) {
    throw new InvalidArgumentException('Cor ou tamanho de medidor desconhecido.');
}
// Em centésimos de ponto percentual, sem float.
$parteDe = fn(int $centavos): int => $total > 0 && $centavos > 0 ? min(10000, intdiv($centavos * 10000, $total)) : 0;
$largura = fn(int $parte): string => rtrim(rtrim(sprintf('%d.%02d', intdiv($parte, 100), $parte % 100), '0'), '.') . '%';
$parte = $parteDe($valor);
$comPrevisto = ($previsto ?? 0) > 0 ? $parteDe(max(0, $valor) + $previsto) : 0;
?>
<svg class="medidor medidor--<?= $tamanho ?>" width="100%" aria-hidden="true" focusable="false"><rect class="medidor__trilho" width="100%" height="100%"/><?php if ($comPrevisto > $parte) : ?><rect class="medidor__previsto medidor__valor--<?= $cor ?>" width="<?= $largura($comPrevisto) ?>" height="100%"/><?php endif; ?><?php if ($parte > 0) : ?><rect class="medidor__valor medidor__valor--<?= $cor ?>" width="<?= $largura($parte) ?>" height="100%"/><?php endif; ?></svg>
