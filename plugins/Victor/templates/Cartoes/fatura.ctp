<?php
/**
 * Uma fatura (HU-17; Figma: Co-fatura-inter e Ce-fatura-inter): os meses em volta com o total
 * e a situação (cinco no computador, três no celular), as compras, o resumo e a conferência
 * com o aplicativo do banco. Tocar numa compra abre a gaveta da compra, com Editar e Excluir
 * (HU-20); o restante e os juros de um pagamento parcial abrem como movimentação (HU-12).
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Cartao $cartao
 * @var array<\Financeiro\Model\Entity\Cartao> $cartoes Os cartões ativos, para as abas.
 * @var list<array<string, mixed>> $linha FaturasDoCartao::linhaDoTempo() dentro dos limites (HU-36).
 * @var array<string, mixed> $fatura A fatura aberta na tela.
 * @var list<array<string, mixed>> $compras FaturasDoCartao::compras()
 * @var array<string, mixed>|null $detalhe A compra na gaveta (HU-20).
 * @var array<string, mixed>|null $edicao O formulário da compra, na gaveta (HU-20).
 */
use App\Apoio\Formatador;
use Financeiro\Enum\Banco;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$endereco = '/pessoal/cartoes/' . $cartao->id . '/faturas/';
$mes = $fatura['mes']->format('Y-m');
$linhaDeResumo = fn(string $titulo, string $valor): string => $this->element('linha', [
    'titulo' => $titulo,
    'descricao' => null,
    'icone' => null,
    'cor' => 'principal',
    'url' => null,
    'tipo' => null,
    'valor' => $valor,
    'atributos' => [],
]);
if ($fatura['falta'] > 0 && $fatura['situacao'] !== 'futura') {
    $this->start('acoes');
    echo $this->element('botao', [
        'texto' => 'Pagar fatura',
        'variacao' => 'secundario',
        'icone' => 'check-circle',
        'imagem' => null,
        'tipo' => 'button',
        'url' => $endereco . $mes . '/pagar',
        'desativado' => false,
        'carregando' => false,
        'atributos' => [],
    ]);
    $this->end();
}
$fechou = in_array($fatura['situacao'], ['aberta', 'futura'], true) ? 'Fecha em' : 'Fechou em';
$resumo = '<p class="fatura__total">' . h($moeda($fatura['total'])) . '</p>'
    . '<div class="fatura__datas">'
    . $linhaDeResumo($fechou, Formatador::formatarData($fatura['fecha_em']))
    . $linhaDeResumo('Vence em', Formatador::formatarData($fatura['vence_em']))
    . $linhaDeResumo('Débito na', (string)($cartao->conta_pagamento?->nome ?? 'Conta não escolhida'))
    . ($fatura['pago'] > 0 ? $linhaDeResumo('Pago', $moeda($fatura['pago'])) : '')
    . ($fatura['rolado'] > 0 ? $linhaDeResumo('Passou para a seguinte', $moeda($fatura['rolado'])) : '')
    . ($fatura['falta'] > 0 && $fatura['falta'] !== $fatura['total'] ? $linhaDeResumo('Falta pagar', $moeda($fatura['falta'])) : '')
    . '</div>';

$informado = $fatura['informado'];
$resultado = '';
if ($informado !== null) {
    $diferenca = $informado - $fatura['total'];
    [$classe, $icone, $titulo, $texto] = $diferenca === 0
        ? ['ok', 'check-circle', 'Os valores batem', 'Nenhuma diferença encontrada.']
        : ['diferente', 'warning', 'Os valores não batem', sprintf('O banco mostra %s a %s que aqui.', $moeda(abs($diferenca)), $diferenca > 0 ? 'mais' : 'menos')];
    $resultado = '<div class="conferir__resultado conferir__resultado--' . $classe . '" role="status">'
        . $this->element('icone', ['nome' => $icone, 'preenchido' => true])
        . '<div class="conferir__texto"><strong class="conferir__titulo">' . h($titulo) . '</strong> '
        . '<span class="conferir__detalhe">' . h($texto) . '</span></div></div>';
}
$conferir = $this->Form->create(null, ['url' => $endereco . $mes . '/conferir', 'class' => 'conferir'])
    . $this->Form->control('total', [
        'label' => 'Total no aplicativo do banco',
        'value' => $informado === null ? '' : Formatador::formatarCampo($informado),
        'inputmode' => 'decimal',
        'autocomplete' => 'off',
        'placeholder' => '0,00',
        'required' => false,
    ])
    . '<button type="submit" class="botao botao--secundario">Conferir</button>'
    . $this->Form->end()
    . $resultado;
?>
<div class="fatura fatura--<?= Banco::cor($cartao->conta?->banco) ?>">
    <?= $this->element('Victor.abas_cartoes', ['cartoes' => $cartoes, 'atual' => $cartao->id, 'mes' => $mes]) ?>

    <nav class="faixa-faturas" aria-label="Faturas de outros meses">
        <ol class="faixa-faturas__lista">
            <?php foreach ($linha as $item) : ?>
                <li class="faixa-faturas__item<?= abs($item['mes']->diffInMonths($fatura['mes'], false)) === 2 ? ' faixa-faturas__item--longe' : '' ?>">
                    <a class="faixa-faturas__mes" href="<?= h($this->Url->build($endereco . $item['mes']->format('Y-m'))) ?>"<?= $item['mes']->equals($fatura['mes']) ? ' aria-current="page"' : '' ?>>
                        <span class="faixa-faturas__nome"><?= h(mb_convert_case(Formatador::nomeDoMes($item['mes']), MB_CASE_TITLE)) ?></span>
                        <span class="faixa-faturas__valor"><?= h($moeda($item['total'])) ?></span>
                        <?= $this->element('Victor.situacao_fatura', ['situacao' => $item['situacao']]) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    </nav>

    <div class="extrato__colunas fatura__colunas">
        <div class="extrato__coluna extrato__coluna--principal">
            <section class="secao" aria-labelledby="compras-titulo">
                <h2 class="secao__titulo" id="compras-titulo"><?= h('Compras, ' . $moeda($fatura['total'])) ?></h2>
                <div class="secao__corpo">
                    <?php if ($compras === []) : ?>
                        <p class="extrato__nada">Nenhuma compra nesta fatura.</p>
                    <?php else : ?>
                        <ul class="movimentacoes__itens">
                            <?php foreach ($compras as $compra) : ?>
                                <?= $this->element('Financeiro.movimentacao', [
                                    'item' => [
                                        'titulo' => $compra['titulo'],
                                        'detalhe' => $compra['detalhe'],
                                        'conta' => '',
                                        'valor' => $compra['valor'],
                                        'neutro' => true,
                                        'marca' => null,
                                        'icone' => $compra['icone'] ?? 'tag',
                                        'cor' => $compra['cor'],
                                    ],
                                    'url' => $compra['compra']
                                        ? $endereco . $mes . '/compras/' . $compra['id']
                                        : '/pessoal/movimentacoes/' . $compra['id'],
                                ]) ?>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <div class="extrato__coluna extrato__coluna--lado">
            <?= $this->element('secao', ['id' => 'resumo', 'titulo' => 'Resumo', 'conteudo' => $resumo, 'complemento' => null, 'descricao' => null]) ?>
            <?= $this->element('secao', ['id' => 'conferir', 'titulo' => 'Conferir com o banco', 'conteudo' => $conferir, 'complemento' => null, 'descricao' => null]) ?>
        </div>
    </div>
</div>
<?php if ($detalhe !== null) : ?>
    <?= $this->element('Victor.compra_detalhe', ['detalhe' => $detalhe, 'fatura' => $endereco . $mes]) ?>
<?php elseif ($edicao !== null) : ?>
    <?= $this->element('gaveta', [
        'id' => 'editar-compra',
        'titulo' => 'Editar compra',
        'fechar' => $edicao['endereco'],
        'conteudo' => $this->element('Financeiro.formulario_gasto', [
    'previaDasFaturas' => '/pessoal/lancar/faturas',
            'form' => $edicao['form'],
            'hoje' => $edicao['hoje'],
            'acao' => $edicao['endereco'] . '/editar',
            'ocultos' => ['versao' => (string)$edicao['versao']],
            'voltar' => $edicao['endereco'],
            'botao' => 'Salvar alterações',
            'atalhos' => $edicao['atalhos'],
            'descricoes' => $edicao['descricoes'],
            'categorias' => $edicao['categorias'],
            'contas' => [],
            'cartoes' => [],
            'compra' => $edicao['compra'],
        ]),
    ]) ?>
<?php endif; ?>
