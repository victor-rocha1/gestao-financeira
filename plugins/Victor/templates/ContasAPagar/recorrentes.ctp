<?php
/**
 * Recorrentes (HU-34 C6; Figma: Co-recorrentes e Ce-recorrentes): as contas fixas e as
 * assinaturas em vigor, com o total de cada grupo, e o custo fixo por mês e por ano.
 *
 * @var \App\View\AppView $this
 * @var array{contas_fixas: list<\Financeiro\Model\Entity\Recorrencia>, assinaturas: list<\Financeiro\Model\Entity\Recorrencia>, totais: array<string, int>, por_mes: int, por_ano: int} $recorrentes
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$quando = function ($recorrencia): string {
    $texto = (int)$recorrencia->intervalo_meses === 12
        ? 'Todo ano, dia ' . $recorrencia->dia_vencimento . ' de ' . Formatador::nomeDoMes(new Date($recorrencia->inicia_em->format('Y-m-01')))
        : 'Todo dia ' . $recorrencia->dia_vencimento;

    return $texto . ($recorrencia->valor_varia ? ', valor varia' : '');
};
$grupo = function (string $id, string $titulo, string $chave) use ($recorrentes, $moeda, $quando): string {
    if ($recorrentes[$chave] === []) {
        return '';
    }
    $itens = '';
    foreach ($recorrentes[$chave] as $recorrencia) {
        $itens .= $this->element('linha', [
            'titulo' => (string)$recorrencia->nome,
            'descricao' => $quando($recorrencia),
            'icone' => $chave === 'assinaturas' ? 'repeat' : 'calendar-blank',
            'cor' => 'principal',
            'valor' => $moeda((int)$recorrencia->valor_centavos),
            'complemento' => null,
            'url' => '/pessoal/contas-fixas/' . $recorrencia->id . '/editar',
            'tipo' => null,
            'atributos' => [],
        ]);
    }

    return $this->element('secao', [
        'id' => $id,
        'titulo' => $titulo . ', ' . $moeda($recorrentes['totais'][$chave]),
        'conteudo' => $itens,
        'complemento' => null,
        'descricao' => null,
    ]);
};
?>
<div class="pagamentos">
    <?= $this->element('abas_contas_a_pagar', ['nasRecorrentes' => true]) ?>

    <?php if ($recorrentes['contas_fixas'] === [] && $recorrentes['assinaturas'] === []) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhuma conta recorrente',
            'texto' => 'Cadastre as contas fixas e as assinaturas para ver o custo fixo do mês.',
            'acao' => $this->element('botao', [
                'texto' => 'Cadastrar conta fixa',
                'icone' => 'plus',
                'url' => '/pessoal/contas-fixas/nova',
                'variacao' => 'principal',
                'imagem' => null,
                'tipo' => 'button',
                'desativado' => false,
                'carregando' => false,
                'atributos' => [],
            ]),
        ]) ?>
    <?php else : ?>
        <?= $grupo('contas-fixas', 'Contas fixas', 'contas_fixas') ?>
        <?= $grupo('assinaturas', 'Assinaturas', 'assinaturas') ?>

        <?= $this->element('secao', [
            'id' => 'custo-fixo',
            'titulo' => 'Custo fixo',
            'conteudo' => '<p class="pagamentos__ajuda">Por mês</p>'
                . '<p class="pagamentos__impostos">' . h($moeda($recorrentes['por_mes'])) . '</p>'
                . '<p class="pagamentos__ajuda">' . h(sprintf('São %s em um ano, se nada mudar.', $moeda($recorrentes['por_ano']))) . '</p>'
                . '<p class="pagamentos__ajuda">' . h(sprintf('%d %s neste mês.', $recorrentes['cobrancas'], $recorrentes['cobrancas'] === 1 ? 'cobrança' : 'cobranças')) . '</p>',
            'complemento' => '<a class="botao botao--discreto" href="/pessoal/contas-fixas">Contas fixas</a>',
            'descricao' => null,
        ]) ?>
    <?php endif; ?>
</div>
