<?php
/**
 * Gráfico de colunas (HU-29; Figma: "Gráfico de colunas" em Relatórios): receitas, despesas e,
 * quando houve, o investido (em amarelo) lado a lado em cada mês, com o valor em reais inteiros
 * em cima. A maior coluna tem a altura toda. Embaixo, a tabela com os valores exatos e quanto
 * sobrou em cada mês. SVG sem estilo inline; com muitos meses, o gráfico rola para o lado.
 *
 * @var \App\View\AppView $this
 * @var list<array{rotulo: string, receitas: int, despesas: int, investido: int, sobra: int}> $meses
 *   Centavos. Investido negativo: resgatou mais do que aplicou.
 * @var string $descricao O que o gráfico mostra, para o leitor de tela.
 */
use App\Apoio\Formatador;

$series = ['receitas' => ['receita', 'Receitas', 'entrada'], 'despesas' => ['despesa', 'Despesas', 'saida']];
if (array_filter(array_column($meses, 'investido')) !== []) {
    $series['investido'] = ['investido', 'Investido', 'aplicacao'];
}
$maior = max([1, ...array_merge(...array_map(fn(string $serie): array => array_column($meses, $serie), array_keys($series)))]);
$altura = fn(int $valor): int => (int)round(100 * max(0, $valor) / $maior);
$sinal = fn(int $valor): string => $valor < 0 ? '− ' : '';
$inteiro = fn(int $valor): string => $sinal($valor) . number_format(intdiv(abs($valor) + 50, 100), 0, ',', '.');
$leitura = $descricao . ': ' . implode('; ', array_map(
    fn(array $mes): string => $mes['rotulo'] . ', ' . implode(', ', array_map(
        fn(string $serie): string => mb_strtolower($series[$serie][1]) . ' ' . Formatador::formatarComSinal($mes[$serie]),
        array_keys($series),
    )),
    $meses,
)) . '.';
?>
<ul class="legenda">
    <?php foreach ($series as [$tipo, $nome]) : ?>
        <li><i class="legenda__cor legenda__cor--<?= $tipo ?>" aria-hidden="true"></i><?= h($nome) ?></li>
    <?php endforeach; ?>
</ul>
<div class="colunas__rolagem" role="region" aria-label="Gráfico mês a mês" tabindex="0">
    <figure class="colunas" role="img" aria-label="<?= h($leitura) ?>">
        <ol class="colunas__meses" aria-hidden="true">
            <?php foreach ($meses as $mes) : ?>
                <li class="colunas__mes">
                    <span class="colunas__par">
                        <?php foreach ($series as $serie => [$tipo]) : ?>
                            <?php $parte = $altura($mes[$serie]); ?>
                            <svg class="colunas__coluna" focusable="false"><rect class="colunas__valor colunas__valor--<?= $tipo ?>" x="10" y="<?= 100 - $parte ?>%" width="18" height="<?= $parte ?>%"/><text class="colunas__numero" x="19" y="<?= 100 - $parte ?>%" dy="-5" text-anchor="middle"><?= h($inteiro($mes[$serie])) ?></text></svg>
                        <?php endforeach; ?>
                    </span>
                    <span class="colunas__nome"><?= h($mes['rotulo']) ?></span>
                </li>
            <?php endforeach; ?>
        </ol>
    </figure>
</div>
<div class="colunas__rolagem" role="region" aria-label="Tabela mês a mês" tabindex="0">
    <table class="colunas__tabela">
        <thead>
            <tr>
                <th scope="col">Mês</th>
                <?php foreach ($series as [, $nome]) : ?>
                    <th scope="col"><?= h($nome) ?></th>
                <?php endforeach; ?>
                <th scope="col">Sobrou</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($meses as $mes) : ?>
                <tr>
                    <th scope="row"><?= h($mes['rotulo']) ?></th>
                    <?php foreach ($series as $serie => [, , $cor]) : ?>
                        <td class="valor--<?= $cor ?>"><?= h(Formatador::formatarComSinal($mes[$serie])) ?></td>
                    <?php endforeach; ?>
                    <td class="colunas__sobra"><?= h(Formatador::formatarComSinal($mes['sobra'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
