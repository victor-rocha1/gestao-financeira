<?php
/**
 * As despesas por categoria e, embaixo, os investimentos em amarelo: têm destino, mas não são
 * gasto. Serve ao relatório do mês e ao do ano. Sem investimento, só as despesas.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $relatorio
 * @var string $despesas HTML das categorias já montado por quem chama (que é responsável pelo h()).
 * @var string $enderecoDoPerfil
 * @var string|null $anterior Nome do mês anterior, para comparar. Nulo: não compara.
 */
use App\Apoio\Formatador;

if ($relatorio['investimentos'] === []) {
    echo $despesas;

    return;
}
?>
<p class="relatorio__grupo"><span>Despesas</span> <strong class="valor--saida"><?= h(Formatador::formatarMoeda($relatorio['despesas'])) ?></strong></p>
<?= $despesas ?>
<p class="relatorio__grupo"><span>Investimentos</span> <strong class="valor--aplicacao"><?= h(Formatador::formatarComSinal($relatorio['fora']['investido'])) ?></strong></p>
<?php foreach ($relatorio['investimentos'] as $item) : ?>
    <a class="relatorio__categoria relatorio__investimento" href="<?= h($enderecoDoPerfil . '/investimentos') ?>">
        <span class="relatorio__cabeca">
            <span class="relatorio__nome"><?= h($item['nome']) ?></span>
            <?php if (isset($item['porcentagem'])) : ?>
                <span class="relatorio__parte"><?= h($item['porcentagem'] . '%') ?></span>
            <?php endif; ?>
            <strong><?= h(Formatador::formatarComSinal($item['valor'])) ?></strong>
        </span>
        <?= $this->element('Financeiro.graficos/medidor', ['valor' => $item['valor'], 'total' => $relatorio['maior'], 'cor' => 'investimento', 'tamanho' => 'normal']) ?>
        <?php if ($anterior !== null) : ?>
            <span class="relatorio__anterior"><?= h("$anterior: " . Formatador::formatarComSinal($item['anterior'])) ?></span>
        <?php endif; ?>
    </a>
<?php endforeach; ?>
