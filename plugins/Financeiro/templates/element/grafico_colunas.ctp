<?php
/**
 * Gráfico de colunas (HU-29; Figma: "Gráfico de colunas" em Relatórios): receitas e despesas
 * lado a lado em cada mês, sobre a linha de base, com o mês embaixo. A maior coluna tem a
 * altura toda. SVG sem estilo inline; o leitor de tela recebe os valores de cada mês.
 *
 * @var \App\View\AppView $this
 * @var list<array{rotulo: string, receitas: int, despesas: int}> $meses Centavos.
 * @var string $descricao O que o gráfico mostra, para o leitor de tela.
 */
use App\Apoio\Formatador;

$maior = max([1, ...array_column($meses, 'receitas'), ...array_column($meses, 'despesas')]);
$altura = fn(int $valor): int => (int)round(100 * max(0, $valor) / $maior);
$leitura = $descricao . ': ' . implode('; ', array_map(
    fn(array $mes): string => sprintf('%s, receitas %s e despesas %s', $mes['rotulo'], Formatador::formatarMoeda($mes['receitas']), Formatador::formatarMoeda($mes['despesas'])),
    $meses,
)) . '.';
?>
<figure class="colunas" role="img" aria-label="<?= h($leitura) ?>">
    <ol class="colunas__meses" aria-hidden="true">
        <?php foreach ($meses as $mes) : ?>
            <li class="colunas__mes">
                <span class="colunas__par">
                    <?php foreach (['receita' => $mes['receitas'], 'despesa' => $mes['despesas']] as $tipo => $valor) : ?>
                        <svg class="colunas__coluna" viewBox="0 0 18 100" preserveAspectRatio="none" focusable="false"><rect class="colunas__valor colunas__valor--<?= $tipo ?>" x="0" y="<?= 100 - $altura($valor) ?>" width="18" height="<?= $altura($valor) ?>"/></svg>
                    <?php endforeach; ?>
                </span>
                <span class="colunas__nome"><?= h($mes['rotulo']) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
</figure>
