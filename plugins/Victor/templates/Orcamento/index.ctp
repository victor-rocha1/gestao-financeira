<?php
/**
 * Orçamento (HU-28; Figma: Co-orçamento e Ce-orçamento).
 *
 * O total usado das categorias com teto (o limite delas), com a faixa e a legenda; embaixo, cada categoria da
 * mais usada para a menos, levando a Movimentações filtrada por ela e pelo mês. O select de mês
 * não está no Figma: serve para ver os meses que passaram. Gastos sem teto ficam num bloco
 * à parte, fora do total, e as metas (a fatura do cartão e o que guardar nos investimentos)
 * noutro, porque as compras do cartão já contam nas categorias. No celular, a etiqueta e a legenda ficam curtas. O que ainda vai cair no mês
 * aparece mais claro na barra. Definir tetos abre por cima, numa gaveta.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $orcamento OrcamentoDoMes::ler()
 * @var array<int, int> $previstos OrcamentoDoMes::previstos(), por categoria.
 * @var array<string, mixed>|null $tetos O formulário dos tetos, aberto na gaveta.
 * @var list<array<string, mixed>> $metas OrcamentoDoMes::metas()
 * @var array<string, string> $meses Os meses para escolher ("2027-05" => "Maio de 2027").
 * @var string $mes O mês aberto (AAAA-MM).
 * @var \Financeiro\Service\ListaDeCategorias $lista Para o ícone e a cor de cada categoria.
 */
use App\Apoio\Formatador;
use Financeiro\Enum\FaixaDoOrcamento;
use Financeiro\Service\OrcamentoDoMes;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$medidor = fn(int $valor, int $total, string $cor, string $tamanho = 'normal', int $previsto = 0): string => $this->element('Financeiro.graficos/medidor', [
    'valor' => $valor,
    'previsto' => $previsto,
    'total' => $total,
    'cor' => $cor,
    'tamanho' => $tamanho,
]);
// A etiqueta da faixa; no celular, a da categoria fica só com a porcentagem.
$faixa = function (FaixaDoOrcamento $faixa, ?int $porcentagem = null): string {
    $texto = $porcentagem === null
        ? h($faixa->rotulo())
        : h("$porcentagem%") . '<span class="orcamento__longo">' . h(', ' . mb_strtolower($faixa->rotulo())) . '</span>';

    return '<span class="faixa faixa--' . $faixa->value . '">' . $texto . '</span>';
};
$restam = fn(int $resta): string => '<span class="orcamento__resta"><strong>' . h($moeda(abs($resta))) . '</strong> '
    . '<span>' . ($resta < 0 ? 'passou' : 'restam') . '</span></span>';

// "Ainda vão cair R$ 50,00. Deve fechar em 70% do teto.": o que resta já tem dono.
$aindaVaiCair = function (array $uso, int $previsto) use ($moeda): string {
    if ($previsto <= 0) {
        return '';
    }
    $fim = OrcamentoDoMes::fechamento($uso, $previsto);

    return '<span class="orcamento__previsto' . ($fim['resta'] < 0 ? ' orcamento__previsto--passa' : '') . '">' . h(sprintf('Ainda vão cair %s. ', $moeda($previsto))
        . ($fim['resta'] < 0 ? sprintf('Vai passar %s do teto.', $moeda(-$fim['resta'])) : sprintf('Deve fechar em %d%% do teto.', $fim['porcentagem']))) . '</span>';
};

// Uma linha com o medidor: a categoria ou a meta.
$linhaDoUso = fn(string $nome, string $url, string $icone, string $cor, array $uso, string $etiqueta, string $resta, int $previsto = 0, ?string $corDaBarra = null): string => '<a class="orcamento__item" href="' . h($url) . '">'
    . '<span class="orcamento__linha"><span class="linha__icone linha__icone--' . h($cor) . '">' . $this->element('icone', ['nome' => $icone, 'preenchido' => true]) . '</span>'
    . '<span class="orcamento__texto"><span class="orcamento__nome">' . h($nome) . '</span>'
    . '<span class="orcamento__uso"><span class="orcamento__longo">R$ </span>' . h(Formatador::formatarCampo($uso['gasto']) . ' de ' . $moeda($uso['limite'])) . '</span></span>'
    . $etiqueta . $resta . '</span>'
    . $medidor($uso['gasto'], $uso['limite'], $corDaBarra ?? $uso['faixa']->value, 'normal', $previsto) . $aindaVaiCair($uso, $previsto) . '</a>';

$this->start('acoes');
echo $this->element('botao', ['texto' => 'Definir tetos', 'variacao' => 'secundario', 'icone' => 'pencil-simple', 'url' => '/pessoal/orcamento/tetos']);
$this->end();

$total = $orcamento['total'];
// A parte de uma principal com teto já está no teto dela.
$previstoTotal = array_sum(array_map(fn(array $item): int => $item['jaContada'] ? 0 : ($previstos[$item['categoria']->id] ?? 0), $orcamento['itens']));
?>
<div class="orcamento" x-data="filtros">
    <?= $this->Form->create(null, ['type' => 'get', 'url' => '/pessoal/orcamento', 'class' => 'filtros extrato__filtros', 'x-on:change' => 'enviar']) ?>
        <?= $this->Form->control('mes', ['type' => 'select', 'label' => 'Mês', 'options' => $meses, 'value' => $mes, 'required' => false]) ?>
        <button type="submit" class="botao botao--secundario filtros__enviar">Ver mês</button>
    <?= $this->Form->end() ?>

    <?php if ($total === null) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => in_array('fatura', array_column($metas, 'tipo'), true) ? 'Nenhum teto por categoria' : 'Nenhum teto definido',
            'texto' => 'Defina quanto pode gastar em cada categoria e na fatura do cartão e acompanhe aqui como o mês está indo.',
            'acao' => $this->element('botao', ['texto' => 'Definir tetos', 'url' => '/pessoal/orcamento/tetos']),
        ]) ?>
    <?php else : ?>
        <section class="orcamento__painel orcamento__total" aria-label="Total do mês">
            <div class="orcamento__cabeca">
                <div>
                    <p class="orcamento__porcentagem"><?= h($total['porcentagem'] . '% usado') ?></p>
                    <p class="orcamento__resumo"><?= h($moeda($total['gasto']) . ' de ' . $moeda($total['limite']) . '. '
                        . ($total['resta'] < 0 ? 'Passou ' . $moeda(-$total['resta']) : 'Restam ' . $moeda($total['resta'])) . '.') ?></p>
                </div>
                <?= $faixa($total['faixa']) ?>
            </div>
            <?= $medidor($total['gasto'], $total['limite'], $total['faixa']->value, 'grande', $previstoTotal) ?>
            <?= $aindaVaiCair($total, $previstoTotal) ?>
            <ul class="legenda">
                <?php foreach (['tranquilo' => ['Até 70%', ', tranquilo'], 'atencao' => ['De 70% a 90%', ', atenção'], 'critico' => ['Acima de 90%', ', crítico']] as $cor => [$curto, $resto]) : ?>
                    <li><i class="legenda__cor legenda__cor--<?= $cor ?>" aria-hidden="true"></i><span class="orcamento__longo"><?= h($curto . $resto) ?></span><span class="orcamento__curto"><?= h(str_replace('De ', '', $curto)) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="secao" aria-labelledby="por-categoria-titulo">
            <h2 class="secao__titulo" id="por-categoria-titulo">Por categoria</h2>
            <div class="secao__corpo">
                <?php foreach ($orcamento['itens'] as $item) : ?>
                    <?php
                    $categoria = $item['categoria'];
                    $aparencia = $lista->aparencia($categoria);
                    echo $linhaDoUso(
                        // A subcategoria diz de qual principal é.
                        $categoria->nome . ($item['principal'] === null ? '' : ', em ' . $item['principal']),
                        '/pessoal/movimentacoes?' . http_build_query(['categoria' => $categoria->id, 'periodo' => $mes]),
                        $aparencia['icone'] ?? 'tag',
                        $aparencia['cor'],
                        $item,
                        $faixa($item['faixa'], $item['porcentagem']),
                        $restam($item['resta']),
                        $previstos[$categoria->id] ?? 0,
                    );
                    ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($metas !== []) : ?>
        <?php
        $linhas = '';
        foreach ($metas as $meta) {
            if ($meta['tipo'] === 'fatura') {
                $linhas .= $linhaDoUso(
                    'Fatura de ' . Formatador::nomeDoMes($meta['mes']) . ', ' . $meta['nome'],
                    '/pessoal/cartoes/' . $meta['cartao_id'] . '/faturas/' . $meta['mes']->format('Y-m'),
                    'credit-card',
                    'principal',
                    $meta,
                    $faixa($meta['faixa'], $meta['porcentagem']),
                    $restam($meta['resta']),
                );
                continue;
            }
            // Guardar é o contrário de gastar: chegar ao valor é bom. Em amarelo, como todo investimento.
            $falta = $meta['resta'] > 0;
            $linhas .= $linhaDoUso(
                'Guardar em ' . $meta['nome'],
                '/pessoal/investimentos/' . $meta['investimento_id'],
                'piggy-bank',
                'investimento',
                $meta,
                '<span class="faixa faixa--tranquilo">' . h($meta['porcentagem'] . '%') . '<span class="orcamento__longo">, guardado</span></span>',
                '<span class="orcamento__resta"><strong>' . h($falta ? $moeda($meta['resta']) : 'Completo') . '</strong>' . ($falta ? ' <span>faltam</span>' : '') . '</span>',
                corDaBarra: 'investimento',
            );
        }
        ?>
        <?= $this->element('secao', [
            'id' => 'metas',
            'titulo' => 'Cartão e investimentos',
            'conteudo' => $linhas,
            'descricao' => 'Ficam fora do total acima: as compras do cartão já contam nas categorias, e investir não é gasto.',
        ]) ?>
    <?php endif; ?>

    <?php if ($orcamento['semLimite'] !== []) : ?>
        <?php
        $linhas = '';
        foreach ($orcamento['semLimite'] as $item) {
            $aparencia = $lista->aparencia($item['categoria']);
            $linhas .= $this->element('linha', [
                'titulo' => $item['categoria']->nome,
                'icone' => $aparencia['icone'] ?? 'tag',
                'cor' => $aparencia['cor'],
                'url' => '/pessoal/movimentacoes?' . http_build_query(['categoria' => $item['categoria']->id, 'periodo' => $mes]),
                'valor' => $moeda($item['gasto']),
            ]);
        }
        ?>
        <?= $this->element('secao', [
            'id' => 'sem-limite',
            'titulo' => 'Gastos sem teto',
            'conteudo' => $linhas,
            'descricao' => 'Ficam fora do total. O valor é tudo o que saiu na categoria no mês, também o que já tem teto ou é conta fixa. Para acompanhar, toque em Definir tetos.',
        ]) ?>
    <?php endif; ?>
</div>
<?php if ($tetos !== null) : ?>
    <?= $this->element('gaveta', [
        'id' => 'tetos',
        'titulo' => 'Definir tetos',
        'fechar' => '/pessoal/orcamento',
        'conteudo' => $this->element('orcamento/tetos', ['tetos' => $tetos]),
    ]) ?>
<?php endif; ?>
