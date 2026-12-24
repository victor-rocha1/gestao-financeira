<?php
/**
 * Contas a pagar do perfil Pessoal (HU-34; Figma: Co-contas-a-pagar e, na gaveta,
 * Co-contas-a-pagar-condomi-nio): Atrasada, Próximos 7 dias e Depois, cada um com o total,
 * o "Falta pagar no mês", a próxima fatura do cartão (fora do total) e as Pagas, com a fatura.
 *
 * @var \App\View\AppView $this
 * @var \Cake\I18n\Date $hoje
 * @var array{pendentes: list<array<string, mixed>>, pagas: list<array<string, mixed>>, total_pendente: int, total_pago: int} $pagamentos
 * @var array{atrasadas: list<array<string, mixed>>, proximas: list<array<string, mixed>>, depois: list<array<string, mixed>>, totais: array<string, int>, faturas_pagas: list<array<string, mixed>>, proximas_faturas: list<array<string, mixed>>} $grupos
 * @var array<int, string> $contas
 * @var array<string, mixed>|null $pagando A conta da confirmação "já foi paga?".
 */
use App\Apoio\Formatador;
use Financeiro\Service\ContasAPagarDoMes;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$dia = fn($data): string => $data->day . ' de ' . Formatador::nomeDoMes($data);
$quando = function (array $item) use ($hoje, $dia): string {
    // No cartão, entra sozinha no dia; a do dia que passou é a que foi desfeita.
    if (($item['no_cartao'] ?? null) !== null) {
        return $item['vence_em']->greaterThan($hoje)
            ? sprintf('Entra sozinha na fatura do %s em %s', $item['no_cartao'], $dia($item['vence_em']))
            : sprintf('Fora da fatura do %s, era de %s. Toque para lançar', $item['no_cartao'], $dia($item['vence_em']));
    }
    $dias = (int)$hoje->diffInDays($item['vence_em'], false);
    if ($dias < 0) {
        return sprintf('Venceu em %s, há %d %s', $dia($item['vence_em']), -$dias, $dias === -1 ? 'dia' : 'dias');
    }

    return match ($dias) {
        0 => 'Hoje, ' . $dia($item['vence_em']),
        1 => 'Amanhã, ' . $dia($item['vence_em']),
        default => $dia($item['vence_em']),
    };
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
$enderecoDaFatura = fn(array $item): string => '/pessoal/cartoes/' . $item['cartao_id'] . '/faturas/' . $item['competencia']->format('Y-m');
$grupo = function (string $id, string $titulo, string $chave) use ($grupos, $linha, $quando, $moeda, $hoje, $enderecoDaFatura): string {
    if ($grupos[$chave] === []) {
        return '';
    }
    $itens = '';
    foreach ($grupos[$chave] as $item) {
        // A fatura do cartão leva ao pagar da própria fatura.
        $fatura = isset($item['cartao_id']);
        $itens .= $linha([
            'titulo' => $item['nome'],
            'descricao' => $quando($item),
            'icone' => $chave === 'atrasadas' ? 'warning-circle' : ($fatura || ($item['no_cartao'] ?? null) !== null ? 'credit-card' : 'calendar-blank'),
            'cor' => $chave === 'atrasadas' ? 'erro' : 'principal',
            'valor' => $moeda($item['valor']),
            'url' => $fatura
                ? $enderecoDaFatura($item) . '/pagar'
                : ContasAPagarDoMes::caminhoDoPagar('/pessoal/contas-a-pagar', $item, $hoje),
        ]);
    }

    return $this->element('secao', [
        'id' => $id,
        'titulo' => $titulo . ', ' . $moeda($grupos['totais'][$chave]),
        'conteudo' => $itens,
        'complemento' => null,
        'descricao' => null,
    ]);
};
// "Falta pagar no mês": as contas e cada fatura (Figma: Co-contas-a-pagar).
$partes = '';
if ($grupos['falta']['faturas'] !== []) {
    $partes = '<dl class="pagamentos__partes"><div><dt>Contas</dt><dd>' . h($moeda($grupos['falta']['contas'])) . '</dd></div>';
    foreach ($grupos['falta']['faturas'] as $fatura) {
        $partes .= '<div><dt>' . h($fatura['nome']) . '</dt><dd>' . h($moeda($fatura['valor'])) . '</dd></div>';
    }
    $partes .= '</dl>';
}
?>
<div class="pagamentos">
    <?= $this->element('abas_contas_a_pagar', ['nasRecorrentes' => false]) ?>

    <?php if ($grupos['falta']['total'] === 0) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nada a pagar neste mês',
            'texto' => 'As contas fixas e as assinaturas aparecem aqui todo mês, com o vencimento. A conta que não se repete, como o IPVA, entra em Nova conta.',
            'acao' => $this->element('botao', [
                'texto' => 'Nova conta',
                'icone' => 'plus',
                'url' => '/pessoal/contas-a-pagar/nova',
                'variacao' => 'principal',
                'imagem' => null,
                'tipo' => 'button',
                'desativado' => false,
                'carregando' => false,
                'atributos' => [],
            ]),
        ]) ?>
    <?php else : ?>
        <?= $grupo('atrasadas', 'Atrasada', 'atrasadas') ?>
        <?= $grupo('proximas', 'Próximos 7 dias', 'proximas') ?>
        <?= $grupo('depois', 'Depois', 'depois') ?>

        <?= $this->element('secao', [
            'id' => 'falta-pagar',
            'titulo' => 'Falta pagar no mês',
            'conteudo' => '<p class="pagamentos__impostos">' . h($moeda($grupos['falta']['total'])) . '</p>'
                . $partes
                . '<p class="pagamentos__ajuda">Tudo isso já está descontado do disponível no Início.</p>',
            'complemento' => '<span class="pagamentos__atalhos"><a class="botao botao--discreto" href="/pessoal/contas-a-pagar/nova">Nova conta</a>'
                . '<a class="botao botao--discreto" href="/pessoal/contas-fixas">Contas fixas</a></span>',
            'descricao' => null,
        ]) ?>
    <?php endif; ?>

    <?php if ($grupos['proximas_faturas'] !== []) : ?>
        <?php
        $proximas = '';
        foreach ($grupos['proximas_faturas'] as $item) {
            $proximas .= $linha([
                'titulo' => $item['nome'],
                'descricao' => 'Vence em ' . $dia($item['vence_em']) . ($item['situacao'] === 'aberta' ? ', ainda recebe compras' : ', já fechou'),
                'icone' => 'credit-card',
                'valor' => $moeda($item['valor']),
                'url' => $enderecoDaFatura($item),
            ]);
        }
        echo $this->element('secao', [
            'id' => 'proxima-fatura',
            'titulo' => (count($grupos['proximas_faturas']) === 1 ? 'Próxima fatura, ' : 'Próximas faturas, ') . $moeda(array_sum(array_column($grupos['proximas_faturas'], 'valor'))),
            'conteudo' => $proximas,
            'complemento' => null,
            'descricao' => 'Não vence neste mês, mas já está descontada do disponível no Início.',
        ]);
        ?>
    <?php endif; ?>

    <?php
    $itensPagos = array_merge($pagamentos['pagas'], $grupos['faturas_pagas']);
    usort($itensPagos, fn(array $a, array $b): int => [$a['vence_em'], $a['nome']] <=> [$b['vence_em'], $b['nome']]);
    ?>
    <?php if ($itensPagos !== []) : ?>
        <?php
        $pagas = '';
        foreach ($itensPagos as $item) {
            $pagas .= $linha([
                'titulo' => $item['nome'],
                'descricao' => 'Paga em ' . $dia($item['pago_em']),
                'icone' => 'check-circle',
                'cor' => 'sucesso',
                'valor' => $moeda($item['valor']),
                'url' => match (true) {
                    isset($item['cartao_id']) => $enderecoDaFatura($item),
                    $item['lancamento_id'] === null => null,
                    default => '/pessoal/movimentacoes/' . $item['lancamento_id'],
                },
            ]);
        }
        echo $this->element('secao', [
            'id' => 'pagas',
            'titulo' => 'Pagas, ' . $moeda(array_sum(array_column($itensPagos, 'valor'))),
            'conteudo' => $pagas,
            'complemento' => null,
            'descricao' => null,
        ]);
        ?>
    <?php endif; ?>
</div>

<?= $pagando === null ? '' : $this->element('Financeiro.confirmar_pagamento', ['lista' => '/pessoal/contas-a-pagar', 'livre' => 'O seu disponível no Início não muda.']) ?>
