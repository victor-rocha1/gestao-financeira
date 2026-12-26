<?php
/**
 * Gráfico de barras por mês (HU-17 e HU-19; Figma: "Faturas de 2027" e "Quando o peso
 * diminui"): o valor em reais inteiros em cima, a barra e o mês embaixo. A barra mais alta tem
 * a altura toda. Desenhado em SVG, sem estilo inline (a política de conteúdo não aceita).
 *
 * @var \App\View\AppView $this
 * @var list<array{rotulo: string, valor: int}> $barras Valor em centavos.
 * @var string $cor Cor das barras: inter, bradesco, neutro (Banco::cor()) ou principal.
 */
if (!in_array($cor, ['inter', 'bradesco', 'neutro', 'principal'], true)) {
    throw new InvalidArgumentException("Cor de gráfico desconhecida: $cor");
}
$maior = max([1, ...array_column($barras, 'valor')]);
?>
<ol class="grafico-ano">
    <?php foreach ($barras as $barra) : ?>
        <?php
        $valor = max(0, $barra['valor']);
        $altura = (int)round(100 * $valor / $maior);
        ?>
        <li class="grafico-ano__mes">
            <span class="grafico-ano__valor"><?= h(number_format(intdiv($valor + 50, 100), 0, ',', '.')) ?></span>
            <svg class="grafico-ano__barra" viewBox="0 0 10 100" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="grafico-ano__preenchido grafico-ano__preenchido--<?= $cor ?>" x="0" y="<?= 100 - $altura ?>" width="10" height="<?= $altura ?>"/></svg>
            <span class="grafico-ano__nome"><?= h($barra['rotulo']) ?></span>
        </li>
    <?php endforeach; ?>
</ol>
