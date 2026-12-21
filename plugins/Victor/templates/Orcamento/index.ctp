<?php
/**
 * Orçamento (HU-28; Figma: Co-orçamento e Ce-orçamento).
 *
 * O total usado das categorias com limite, com a faixa e a legenda; embaixo, cada categoria da
 * mais usada para a menos, levando a Movimentações filtrada por ela e pelo mês. O select de mês
 * não está no Figma: serve para ver os meses que passaram. Gastos sem limite ficam num bloco
 * à parte, fora do total. No celular, a etiqueta e a legenda ficam curtas.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $orcamento OrcamentoDoMes::ler()
 * @var array<string, string> $meses Os meses para escolher ("2027-05" => "Maio de 2027").
 * @var string $mes O mês aberto (AAAA-MM).
 * @var \Financeiro\Service\ListaDeCategorias $lista Para o ícone e a cor de cada categoria.
 */
use App\Apoio\Formatador;
use Financeiro\Enum\FaixaDoOrcamento;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$botao = fn(array $dados): string => $this->element('botao', $dados + [
    'variacao' => 'secundario',
    'icone' => null,
    'imagem' => null,
    'tipo' => 'button',
    'url' => null,
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);
$medidor = fn(int $valor, int $total, string $cor, string $tamanho = 'normal'): string => $this->element('Financeiro.medidor', [
    'valor' => $valor,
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

$this->start('acoes');
echo $botao(['texto' => 'Categorias e limites', 'url' => '/pessoal/categorias']);
$this->end();

$total = $orcamento['total'];
?>
<div class="orcamento" x-data="filtros">
    <?= $this->Form->create(null, ['type' => 'get', 'url' => '/pessoal/orcamento', 'class' => 'filtros extrato__filtros', 'x-on:change' => 'enviar']) ?>
        <?= $this->Form->control('mes', ['type' => 'select', 'label' => 'Mês', 'options' => $meses, 'value' => $mes, 'required' => false]) ?>
        <button type="submit" class="botao botao--secundario filtros__enviar">Ver mês</button>
    <?= $this->Form->end() ?>

    <?php if ($total === null) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhum limite definido',
            'texto' => 'Defina quanto pode gastar em cada categoria e acompanhe aqui como o mês está indo.',
            'acao' => $botao(['texto' => 'Definir limites', 'variacao' => 'principal', 'url' => '/pessoal/categorias']),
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
            <?= $medidor($total['gasto'], $total['limite'], $total['faixa']->value, 'grande') ?>
            <ul class="orcamento__legenda">
                <?php foreach (['tranquilo' => ['Até 70%', ', tranquilo'], 'atencao' => ['De 70% a 90%', ', atenção'], 'critico' => ['Acima de 90%', ', crítico']] as $cor => [$curto, $resto]) : ?>
                    <li><i class="orcamento__cor orcamento__cor--<?= $cor ?>" aria-hidden="true"></i><span class="orcamento__longo"><?= h($curto . $resto) ?></span><span class="orcamento__curto"><?= h(str_replace('De ', '', $curto)) ?></span></li>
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
                    $url = '/pessoal/movimentacoes?' . http_build_query(['categoria' => $categoria->id, 'periodo' => $mes]);
                    ?>
                    <a class="orcamento__item" href="<?= h($url) ?>">
                        <span class="orcamento__linha">
                            <span class="linha__icone linha__icone--<?= h($aparencia['cor']) ?>"><?= $this->element('icone', ['nome' => $aparencia['icone'] ?? 'tag', 'preenchido' => true]) ?></span>
                            <span class="orcamento__texto">
                                <span class="orcamento__nome"><?= h($categoria->nome) ?></span>
                                <span class="orcamento__uso"><span class="orcamento__longo">R$ </span><?= h(Formatador::formatarCampo($item['gasto']) . ' de ' . $moeda($item['limite'])) ?></span>
                            </span>
                            <?= $faixa($item['faixa'], $item['porcentagem']) ?>
                            <?= $restam($item['resta']) ?>
                        </span>
                        <?= $medidor($item['gasto'], $item['limite'], $item['faixa']->value) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($orcamento['semLimite'] !== []) : ?>
        <?php
        $linhas = '';
        foreach ($orcamento['semLimite'] as $item) {
            $aparencia = $lista->aparencia($item['categoria']);
            $linhas .= $this->element('linha', [
                'titulo' => $item['categoria']->nome,
                'descricao' => null,
                'icone' => $aparencia['icone'] ?? 'tag',
                'cor' => $aparencia['cor'],
                'url' => '/pessoal/movimentacoes?' . http_build_query(['categoria' => $item['categoria']->id, 'periodo' => $mes]),
                'tipo' => null,
                'valor' => $moeda($item['gasto']),
                'complemento' => null,
                'atributos' => [],
            ]);
        }
        ?>
        <?= $this->element('secao', [
            'id' => 'sem-limite',
            'titulo' => 'Gastos sem limite',
            'conteudo' => $linhas,
            'complemento' => null,
            'descricao' => 'Ficam fora do total. Defina um limite em Categorias e limites.',
        ]) ?>
    <?php endif; ?>
</div>
