<?php
/**
 * Pagamentos da empresa (HU-33 F6; Figma: Co-vr-pagamentos, Ce-vr-pagamentos e, na gaveta,
 * Co-vr-pagar-contabilidade): "A pagar" e "Pagos" do mês, o separado para impostos e o cartão.
 *
 * @var \App\View\AppView $this
 * @var \Cake\I18n\Date $hoje
 * @var array{pendentes: list<array<string, mixed>>, pagas: list<array<string, mixed>>, total_pendente: int, total_pago: int} $pagamentos
 * @var int $impostos
 * @var list<\Financeiro\Model\Entity\Cartao> $cartoes
 * @var array<int, string> $contas
 * @var array<string, mixed>|null $pagando A conta da confirmação "já foi paga?".
 */
use App\Apoio\Formatador;
use Cake\Core\Configure;
use Financeiro\Service\ContasAPagarDoMes;

$empresa = (string)Configure::read('identidade.empresa.nome');
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$quando = function (array $item) use ($hoje): string {
    $dia = $item['vence_em']->day . ' de ' . Formatador::nomeDoMes($item['vence_em']);
    $dias = (int)$hoje->diffInDays($item['vence_em'], false);
    // No cartão, entra sozinha no dia; a do dia que passou é a que foi desfeita.
    if ($item['no_cartao'] !== null) {
        return $dias > 0 ? "Entra sozinha na fatura do {$item['no_cartao']} em $dia" : "Fora da fatura do {$item['no_cartao']}, era de $dia. Toque para lançar";
    }
    if ($dias < 0) {
        return "$dia, atrasado";
    }

    return $dias === 0 ? "$dia, hoje" : sprintf('%s, em %d %s', $dia, $dias, $dias === 1 ? 'dia' : 'dias');
};
$linha = fn(array $dados): string => $this->element('linha', $dados + [
    'descricao' => null,
    'icone' => null,
    'cor' => 'principal',
    'valor' => null,
    'complemento' => null,
    'url' => null,
    'tipo' => null,
    'atributos' => [],
]);

$aPagar = '';
foreach ($pagamentos['pendentes'] as $item) {
    $aPagar .= $linha([
        'titulo' => $item['nome'],
        'descricao' => $quando($item),
        'icone' => $item['no_cartao'] !== null ? 'credit-card' : 'calendar-blank',
        'valor' => $moeda($item['valor']),
        'url' => $item['recorrencia_id'] !== null ? ContasAPagarDoMes::caminhoDoPagar('/vr/pagamentos', $item, $hoje) : null,
    ]);
}
if ($aPagar === '') {
    $aPagar = $this->element('estado_vazio', [
        'titulo' => 'Nada a pagar neste mês',
        'texto' => 'As contas fixas da empresa aparecem aqui todo mês, com o vencimento.',
        'acao' => $this->element('botao', [
            'texto' => 'Cadastrar conta fixa',
            'icone' => 'plus',
            'url' => '/vr/contas-fixas/nova',
            'variacao' => 'principal',
            'imagem' => null,
            'tipo' => 'button',
            'desativado' => false,
            'carregando' => false,
            'atributos' => [],
        ]),
    ]);
}
$pagos = '';
foreach ($pagamentos['pagas'] as $item) {
    $pagos .= $linha([
        'titulo' => $item['nome'],
        'descricao' => 'Pago em ' . $item['pago_em']->day . ' de ' . Formatador::nomeDoMes($item['pago_em']),
        'icone' => 'check-circle',
        'cor' => 'sucesso',
        'valor' => $moeda($item['valor']),
        'url' => $item['lancamento_id'] === null ? null : '/vr/movimentacoes/' . $item['lancamento_id'],
    ]);
}
?>
<div class="pagamentos">
    <?= $this->element('secao', [
        'id' => 'a-pagar',
        'titulo' => 'A pagar, ' . $moeda($pagamentos['total_pendente']),
        'conteudo' => $aPagar,
        'complemento' => '<a class="botao botao--discreto" href="/vr/contas-fixas">Contas fixas</a>',
        'descricao' => null,
    ]) ?>

    <?php if ($pagos !== '') : ?>
        <?= $this->element('secao', [
            'id' => 'pagos',
            'titulo' => 'Pagos, ' . $moeda($pagamentos['total_pago']),
            'conteudo' => $pagos,
            'complemento' => null,
            'descricao' => null,
        ]) ?>
    <?php endif; ?>

    <?php
    $separar = '<p class="pagamentos__impostos">' . h($moeda($impostos)) . '</p>'
        . '<p class="pagamentos__ajuda">Guardado para os próximos meses. Já está fora do livre.</p>'
        . $this->Form->create(null, ['url' => '/vr/pagamentos/impostos', 'class' => 'pagamentos__separar'])
        . $this->Form->control('valor', ['label' => 'Valor', 'placeholder' => '0,00', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'required' => false])
        . '<button type="submit" class="botao botao--secundario">Separar mais</button>'
        . ($impostos > 0 ? '<button type="submit" name="operacao" value="tirar" class="botao botao--discreto">Tirar do separado</button>' : '')
        . $this->Form->end();
    echo $this->element('secao', [
        'id' => 'impostos',
        'titulo' => 'Separado para impostos',
        'conteudo' => $separar,
        'complemento' => null,
        'descricao' => null,
    ]);
    ?>

    <?php
    $cartao = $cartoes === []
        ? '<p class="pagamentos__ajuda">Ainda não definido. Quando houver um, a fatura aparece aqui para pagar.</p>'
        : implode('', array_map(fn($item): string => $linha(['titulo' => (string)$item->conta?->nome, 'icone' => 'credit-card', 'url' => '/vr/faturas']), $cartoes));
    echo $this->element('secao', [
        'id' => 'cartao',
        'titulo' => 'Cartão da ' . $empresa,
        'conteudo' => $cartao,
        'complemento' => '<a class="botao botao--discreto" href="/vr/faturas">Ver faturas</a>',
        'descricao' => null,
    ]);
    ?>
</div>

<?= $pagando === null ? '' : $this->element('Financeiro.confirmar_pagamento', ['lista' => '/vr/pagamentos', 'livre' => 'O livre da ' . $empresa . ' não muda.']) ?>
