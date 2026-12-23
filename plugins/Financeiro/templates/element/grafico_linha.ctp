<?php
/**
 * Gráfico de linha por mês (HU-22; Figma: "Evolução do seu saldo" e "Saldo por mês"): a escala
 * em mil reais à esquerda, a grade, a linha e o ponto do último mês, e os meses embaixo, cada
 * um no meio da sua coluna. Desenhado em SVG que estica com o bloco (a linha e o ponto não
 * deformam), sem estilo inline (a política de conteúdo não aceita). O leitor de tela recebe os
 * valores de cada mês.
 *
 * @var \App\View\AppView $this
 * @var list<array{rotulo: string, valor: int}> $pontos Valor em centavos, um por mês.
 * @var bool|null $ocultos Esconde a escala e os valores (HU-37); fica só o desenho.
 * @var string $descricao O que o gráfico mostra, para o leitor de tela.
 */
use App\Apoio\Formatador;

if ($pontos === []) {
    return;
}
$valores = array_column($pontos, 'valor');
$menor = min($valores);
$maior = max($valores);
// Escala de 3 passos redondos (1, 2 ou 5 vezes uma potência de 10, em reais) que cabe tudo.
$passoRedondo = function (float $minimo): int {
    $potencia = 10 ** max(0, (int)floor(log10(max($minimo, 1))));
    foreach ([1, 2, 5, 10] as $fator) {
        if ($fator * $potencia >= $minimo) {
            return (int)($fator * $potencia);
        }
    }

    return (int)(10 * $potencia);
};
$amplitude = $maior - $menor;
$passo = $passoRedondo(max($amplitude, max(abs($maior), 100000) / 10) / 3);
// Linha reta acima de zero fica no meio da grade, não colada embaixo.
$piso = fn(int $passo): int => (int)floor(($amplitude === 0 && $menor > 0 ? $menor - $passo : $menor) / $passo) * $passo;
$base = $piso($passo);
while ($base + 3 * $passo < $maior) {
    $passo = $passoRedondo($passo + 1);
    $base = $piso($passo);
}
$topo = $base + 3 * $passo;
$rotuloDaEscala = function (int $centavos): string {
    $reais = intdiv($centavos, 100);
    if (abs($reais) >= 1000) {
        $mil = $reais / 1000;

        return str_replace('.', ',', (string)round($mil, 1)) . ' mil';
    }

    return (string)$reais;
};
$quantos = count($pontos);
$coordenadas = [];
foreach ($pontos as $i => $ponto) {
    $x = round(100 * ($i + 0.5) / $quantos, 2);
    $y = round(100 - 100 * ($ponto['valor'] - $base) / ($topo - $base), 2);
    $coordenadas[] = "$x $y";
}
$ultimo = end($coordenadas);
$leitura = !empty($ocultos) ? $descricao . ', com os valores ocultos.' : $descricao . ': ' . implode(', ', array_map(
    fn(array $ponto): string => $ponto['rotulo'] . ' ' . Formatador::formatarMoeda($ponto['valor']),
    $pontos,
)) . '.';
?>
<figure class="grafico-linha">
    <div class="grafico-linha__area">
        <ol class="grafico-linha__escala" aria-hidden="true">
            <?php for ($linha = 3; $linha >= 0; $linha--) : ?>
                <li><?= empty($ocultos) ? h($rotuloDaEscala($base + $linha * $passo)) : '' ?></li>
            <?php endfor; ?>
        </ol>
        <svg class="grafico-linha__plano" viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="<?= h($leitura) ?>" focusable="false">
            <?php foreach ([0, 33.33, 66.67, 100] as $altura) : ?>
                <line class="grafico-linha__grade" x1="0" x2="100" y1="<?= $altura ?>" y2="<?= $altura ?>" vector-effect="non-scaling-stroke"/>
            <?php endforeach; ?>
            <?php if ($quantos > 1) : ?>
                <polyline class="grafico-linha__linha" points="<?= implode(' ', $coordenadas) ?>" vector-effect="non-scaling-stroke"/>
            <?php endif; ?>
            <path class="grafico-linha__ponto" d="M <?= $ultimo ?> Z" vector-effect="non-scaling-stroke"/>
        </svg>
    </div>
    <ol class="grafico-linha__meses" aria-hidden="true">
        <?php foreach ($pontos as $ponto) : ?>
            <li><?= h($ponto['rotulo']) ?></li>
        <?php endforeach; ?>
    </ol>
</figure>
