<?php
/**
 * Movimentações (HU-11; Figma: Co-movimentac-o-es, Ce-movimentac-o-es e
 * Co-movimentac-o-es-mercado-no-ano; na empresa, HU-33 F5, Co-vr-movimentac-o-es). Igual nos dois
 * perfis: os endereços saem de `enderecoDoPerfil`.
 *
 * Filtros por GET (busca, período, categoria e conta), o resumo do topo e a lista por dia.
 * Com uma categoria escolhida, o resumo vira o da categoria (gasto no período, média e mês a mês).
 *
 * @var \App\View\AppView $this
 * @var string $enderecoDoPerfil /pessoal ou /vr.
 * @var array<string, mixed> $resultado ListaDeMovimentacoes::listar()
 * @var list<array<string, mixed>> $itens A parte da lista que aparece agora.
 * @var array<string, mixed>|null $proxima Endereço do "Carregar mais".
 * @var array<string, mixed> $filtros
 * @var bool $filtrando
 * @var array<string, string> $periodos
 * @var array<string, array<int, string>> $categorias
 * @var array<int, string> $contas
 * @var array<string, mixed>|null $detalhe ListaDeMovimentacoes::detalhe(), na gaveta (HU-12).
 * @var bool $editavel
 * @var array<string, mixed>|null $edicao O formulário na gaveta: o do gasto (HU-12) ou, pela `forma`, o dos outros tipos (HU-36).
 * @var array<string, mixed>|null $devolucao O "Recebi de volta" de um gasto, na gaveta (HU-36).
 */
use App\Apoio\Formatador;
use Financeiro\Service\Relatorio;

$lista = $enderecoDoPerfil . '/movimentacoes';
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);

if (!$resultado['temAlguma']) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Nenhuma movimentação ainda',
        'texto' => 'Os gastos, as entradas e as transferências aparecem aqui, por dia.',
        'acao' => $this->element('botao', ['texto' => 'Lançar gasto', 'icone' => 'plus', 'url' => $enderecoDoPerfil . '/lancar']),
    ]);

    return;
}

$categoria = $resultado['categoria'];
$resumo = $resultado['resumo'];
// As retiradas de quem guarda dinheiro com você só aparecem na conta onde ele fica (HU-26).
$retiradasDe = $resultado['retiradasDe'];
$retiradas = count($retiradasDe) === 1 ? 'Retiradas de ' . $retiradasDe[0] : 'Retiradas de terceiros';
// Na busca só entra o que foi encontrado: a sobra não diria nada, e o total zerado também não.
$buscando = $filtros['busca'] !== '';
$totais = array_values(array_filter([
    $buscando && $resumo['receitas'] === 0 ? null : ['rotulo' => 'Receitas', 'valor' => $moeda($resumo['receitas']), 'cor' => 'entrada'],
    $buscando && $resumo['despesas'] === 0 ? null : ['rotulo' => 'Suas despesas', 'valor' => $moeda($resumo['despesas']), 'cor' => 'saida'],
    $retiradasDe === [] || ($buscando && $resumo['retiradas'] === 0) ? null : ['rotulo' => $retiradas, 'valor' => $moeda($resumo['retiradas']), 'cor' => 'mae'],
    $resumo['investido'] === 0 ? null : ['rotulo' => $resumo['investido'] < 0 ? 'Resgatado' : 'Investido', 'valor' => $moeda(abs($resumo['investido'])), 'cor' => 'aplicacao'],
    $buscando || !$resultado['temSobra'] ? null : ['rotulo' => $resumo['sobra'] < 0 ? 'Faltou' : 'Sobra', 'valor' => $moeda(abs($resumo['sobra'])), 'cor' => 'principal'],
]));
$dias = [];
foreach ($itens as $item) {
    $dias[$item['data']->format('Y-m-d')][] = $item;
}
?>
<div class="movimentacoes" x-data="filtros">
    <?= $this->Form->create(null, ['type' => 'get', 'url' => $lista, 'class' => 'filtros', 'x-on:change' => 'enviar']) ?>
        <?= $this->Form->control('busca', [
            'type' => 'search',
            'label' => 'Buscar',
            'placeholder' => 'Gasolina, BK, valor',
            'value' => $filtros['busca'],
            'maxlength' => 100,
            'required' => false,
        ]) ?>
        <?= $this->Form->control('periodo', [
            'type' => 'select',
            'label' => 'Período',
            'options' => $periodos,
            'value' => $filtros['periodo'],
            'required' => false,
        ]) ?>
        <?= $this->Form->control('categoria', [
            'type' => 'select',
            'label' => 'Categoria',
            'options' => $categorias,
            'empty' => 'Todas',
            'value' => $filtros['categoria'],
            'required' => false,
        ]) ?>
        <?= $this->Form->control('conta', [
            'type' => 'select',
            'label' => 'Conta',
            'options' => $contas,
            'empty' => 'Todas',
            'value' => $filtros['conta'],
            'required' => false,
        ]) ?>
        <button type="submit" class="botao botao--secundario filtros__enviar">Filtrar</button>
    <?= $this->Form->end() ?>

    <?php if ($categoria !== null) : ?>
        <section class="movimentacoes__painel movimentacoes__categoria" aria-label="Resumo da categoria">
            <div class="movimentacoes__cabeca">
                <h2 class="movimentacoes__titulo"><?= h($categoria['nome']) ?> em <?= h(mb_strtolower($resultado['periodo']['rotulo'])) ?></h2>
                <a class="botao botao--discreto" href="<?= $this->Url->build($lista) ?>">Limpar filtro</a>
            </div>
            <?php
            $partes = [['rotulo' => 'Gasto no período', 'valor' => $moeda($categoria['total']), 'cor' => 'principal']];
            if (count($categoria['meses']) > 1) {
                $partes[] = ['rotulo' => 'Média por mês', 'valor' => $moeda($categoria['media'])];
            }
            echo $this->element('resumo', ['itens' => $partes]);
            ?>
            <?php if (count($categoria['meses']) > 1) : ?>
                <ul class="movimentacoes__meses" aria-label="Mês a mês">
                    <?php foreach ($categoria['meses'] as $mes => $valor) : ?>
                        <li class="movimentacoes__mes">
                            <span><?= h(explode(' de ', Formatador::formatarMes($resultado['periodo']['ano'], $mes))[0]) ?></span>
                            <span><?= h($moeda($valor)) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php elseif ($totais !== []) : ?>
        <section class="movimentacoes__painel" aria-label="Resumo do período">
            <?= $this->element('resumo', ['itens' => $totais]) ?>
            <?php if (!$buscando && $resultado['temSobra']) : ?>
                <p class="movimentacoes__nota"><?= h(Relatorio::explicacao($resumo)) ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="movimentacoes__painel movimentacoes__lista" aria-label="Movimentações">
        <?php if ($itens === []) : ?>
            <?php if ($filtrando) : ?>
                <?= $this->element('estado_vazio', [
                    'titulo' => 'Nada encontrado com esses filtros.',
                    'texto' => 'Tente outra palavra, outro período ou todas as categorias.',
                    'acao' => $this->element('botao', ['texto' => 'Limpar filtros', 'variacao' => 'secundario', 'url' => $lista]),
                ]) ?>
            <?php else : ?>
                <?= $this->element('estado_vazio', [
                    'titulo' => 'Nenhuma movimentação em ' . mb_strtolower($resultado['periodo']['rotulo']) . '.',
                    'texto' => 'O que você lançar neste período aparece aqui.',
                    'acao' => $this->element('botao', ['texto' => 'Lançar gasto', 'icone' => 'plus', 'url' => $enderecoDoPerfil . '/lancar']),
                ]) ?>
            <?php endif; ?>
        <?php endif; ?>
        <?php foreach ($dias as $dia => $doDia) : ?>
            <div class="movimentacoes__dia">
                <h2><?= h(Formatador::formatarDia($doDia[0]['data'])) ?></h2>
                <ul class="movimentacoes__itens">
                    <?php foreach ($doDia as $item) : ?>
                        <?= $this->element('Financeiro.movimentacoes/movimentacao', ['item' => $item, 'url' => $lista . '/' . $item['id']]) ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
        <?php if ($proxima !== null) : ?>
            <a class="botao botao--secundario movimentacoes__mais" href="<?= $this->Url->build($lista . '?' . http_build_query($proxima['?'])) ?>">Carregar mais</a>
        <?php endif; ?>
    </section>
</div>
<?php if ($detalhe !== null) : ?>
    <?= $this->element('Financeiro.movimentacoes/movimentacao_detalhe', ['detalhe' => $detalhe, 'editavel' => $editavel, 'outraTela' => $outraTela ?? null, 'lista' => $lista]) ?>
<?php elseif ($devolucao !== null) : ?>
    <?= $this->element('gaveta', [
        'id' => 'receber-de-volta',
        'titulo' => 'Recebi de volta',
        'fechar' => $lista . '/' . $devolucao['id'],
        'conteudo' => $this->element('Financeiro.formularios/formulario_devolucao', $devolucao + [
            'acao' => $lista . '/' . $devolucao['id'] . '/devolver',
            'voltar' => $lista . '/' . $devolucao['id'],
        ]),
    ]) ?>
<?php elseif ($edicao !== null && $edicao['forma'] === 'valor') : ?>
    <?= $this->element('gaveta', [
        'id' => 'editar-movimentacao',
        'titulo' => 'Corrigir valor',
        'fechar' => $lista . '/' . $edicao['id'],
        'conteudo' => $this->Form->create(null, ['url' => $lista . '/' . $edicao['id'] . '/editar', 'class' => 'lancar', 'novalidate' => true, 'x-data' => 'movimentarConta'])
            . $this->Form->hidden('versao', ['value' => (string)$edicao['versao']])
            . $this->element('valor_grande', ['nome' => 'valor', 'rotulo' => 'Valor certo', 'valor' => $edicao['valor'], 'erro' => $edicao['erro'], 'autofocus' => true])
            . '<p class="formulario__ajuda">' . h($edicao['ajuda']) . '</p>'
            . '<div class="lancar__acoes"><a class="botao botao--secundario" href="' . h($lista . '/' . $edicao['id']) . '">Cancelar</a>'
            . '<button type="submit" class="botao botao--principal">Salvar valor</button></div>'
            . $this->Form->end(),
    ]) ?>
<?php elseif ($edicao !== null && $edicao['forma'] !== 'gasto') : ?>
    <?php $titulos = ['transferir' => 'Editar transferência', 'entrada' => 'Editar entrada', 'retirada' => 'Editar retirada', 'ajustar' => 'Editar ajuste', 'aplicar' => 'Editar aplicação', 'resgatar' => 'Editar resgate']; ?>
    <?= $this->element('gaveta', [
        'id' => 'editar-movimentacao',
        'titulo' => $titulos[$edicao['forma']],
        'fechar' => $lista . '/' . $edicao['id'],
        'conteudo' => $this->element('Financeiro.formularios/formulario_movimento', [
            'form' => $edicao['form'],
            'forma' => $edicao['forma'],
            'hoje' => $edicao['hoje'],
            'acao' => $lista . '/' . $edicao['id'] . '/editar',
            'versao' => $edicao['versao'],
            'voltar' => $lista . '/' . $edicao['id'],
            'contas' => $edicao['contas'],
            'pessoas' => $edicao['pessoas'],
            'entradas' => $edicao['entradas'],
            'aplicacao' => $edicao['aplicacao'],
        ]),
    ]) ?>
<?php elseif ($edicao !== null) : ?>
    <?= $this->element('gaveta', [
        'id' => 'editar-movimentacao',
        'titulo' => 'Editar gasto',
        'fechar' => $lista . '/' . $edicao['id'],
        'conteudo' => $this->element('Financeiro.formularios/formulario_gasto', [
    'previaDasFaturas' => $enderecoDoPerfil . '/lancar/faturas',
            'form' => $edicao['form'],
            'hoje' => $edicao['hoje'],
            'acao' => $lista . '/' . $edicao['id'] . '/editar',
            'ocultos' => ['versao' => (string)$edicao['versao']],
            'voltar' => $lista . '/' . $edicao['id'],
            'botao' => 'Salvar alterações',
            'atalhos' => $edicao['atalhos'],
            'descricoes' => $edicao['descricoes'],
            'categorias' => $edicao['categorias'],
            'contas' => $edicao['contas'],
            'pessoas' => $edicao['pessoas'],
            'cartoes' => [],
        ]),
    ]) ?>
<?php endif; ?>
