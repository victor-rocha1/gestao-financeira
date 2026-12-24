<?php
/**
 * Barra dividida (Figma: "Barra do corte" em Contas bancárias): as partes de uma conta lado a
 * lado, proporcionais ao valor, com o corte inclinado entre elas.
 *
 * Desenho de 1000 por 28 esticado na largura. Sem estilo inline (a política de conteúdo não
 * aceita): a largura está nos pontos e a cor, na classe. É decorativa: quem chama mostra os
 * valores em texto ao lado.
 *
 * Uso: <?= $this->element('Financeiro.barra_dividida', ['partes' => [['valor' => 100, 'cor' => 'inter']]]) ?>
 *
 * @var \App\View\AppView $this
 * @var list<array{valor: int, cor: string}> $partes Na ordem. Valor zerado ou negativo não aparece.
 *   Cores: inter, bradesco, neutro (outro banco), principal, pendentes (contas a pagar), guardar (o que falta aplicar), reservas, mae ou vazia (o que
 *   sobra, em cinza); e as do CoresDaBarra (as 7 das categorias e as extras).
 * @var string|null $tamanho normal (padrão, 28 px) ou grande (o livre no Início).
 */
use Financeiro\Service\CoresDaBarra;

$largura = 1000;
$altura = 28;
// Do Figma: na barra de 656 px, 6,72 de inclinação e 3 de respiro; na do livre (1064 por 72), 17 e 3.
$tamanho ??= 'normal';
[$inclinacao, $respiro] = $tamanho === 'grande' ? [16.0, 2.82] : [10.24, 4.57];

$cores = ['inter', 'bradesco', 'neutro', 'principal', 'pendentes', 'guardar', 'reservas', 'mae', 'vazia', ...CoresDaBarra::LIVRES];
$visiveis = [];
foreach ($partes as $parte) {
    if (!in_array($parte['cor'], $cores, true)) {
        throw new InvalidArgumentException('Cor de barra desconhecida.');
    }
    if ($parte['valor'] > 0) {
        $visiveis[] = $parte;
    }
}
if ($visiveis === []) {
    $visiveis = [['valor' => 1, 'cor' => 'vazia']];
}

$total = array_sum(array_column($visiveis, 'valor'));
$quantas = count($visiveis);
$util = $largura - ($quantas - 1) * $respiro;
$numero = fn(float $x): string => rtrim(rtrim(sprintf('%.2F', $x), '0'), '.');

$poligonos = [];
$acumulado = 0;
// Onde a parte anterior terminou, embaixo e em cima.
$baixo = 0.0;
$cima = 0.0;
foreach ($visiveis as $indice => $parte) {
    $acumulado += $parte['valor'];
    $inicioBaixo = $indice === 0 ? 0.0 : $baixo + $respiro;
    $inicioCima = $indice === 0 ? 0.0 : $cima + $respiro;
    if ($indice === $quantas - 1) {
        $baixo = $cima = (float)$largura;
    } else {
        $meio = $util * $acumulado / $total + $indice * $respiro;
        $baixo = max($inicioBaixo, $meio - $inclinacao / 2);
        $cima = max($inicioCima, $meio + $inclinacao / 2);
    }
    $pontos = [[$inicioCima, 0], [$cima, 0], [$baixo, $altura], [$inicioBaixo, $altura]];
    $poligonos[] = [
        'cor' => $parte['cor'],
        'pontos' => implode(' ', array_map(fn(array $p): string => $numero($p[0]) . ',' . $numero((float)$p[1]), $pontos)),
    ];
}
?>
<span class="barra-dividida<?= $tamanho === 'normal' ? '' : ' barra-dividida--' . h($tamanho) ?>"><svg viewBox="0 0 <?= $largura ?> <?= $altura ?>" preserveAspectRatio="none" aria-hidden="true" focusable="false"><?php foreach ($poligonos as $poligono) : ?><polygon class="barra-dividida__parte barra-dividida__parte--<?= $poligono['cor'] ?>" points="<?= $poligono['pontos'] ?>"/><?php endforeach; ?></svg></span>
