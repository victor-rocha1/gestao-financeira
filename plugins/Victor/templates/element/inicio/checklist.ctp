<?php
/**
 * O checklist do mês no Início (HU-31; protótipo em docs/prototipos/HU-31): "Contas fixas", com
 * a caixa de cada uma, e "Assinaturas", cobradas sozinhas. As abertas primeiro. A caixa é um
 * botão de formulário (marcar ou desmarcar à mão); a do item que o lançamento marcou não muda.
 * Tocar no item aberto leva ao que paga: o Lançar já preenchido, a fatura ou o aplicar. O lápis
 * dele e o toque na assinatura corrigem o cadastro (o valor, o dia) e voltam ao Início.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $checklist ChecklistDoMes::ler()
 */
use App\Apoio\Formatador;
use App\Apoio\Mascara;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Service\ChecklistDoMes;

$moeda = fn(int $centavos): string => Mascara::moeda($centavos, !empty($valoresOcultos));
$data = fn($dia): string => Formatador::formatarData($dia);
$mes = $checklist['mes'];
$nomeDoMes = Formatador::nomeDoMes($mes);

// Para onde leva o item: o que paga, quando aberto; o que pagou, quando dá para ver.
$endereco = function (array $item) use ($mes): ?string {
    return match ($item['tipo']) {
        TipoRecorrencia::Fatura => $item['cartao_id'] === null ? null
            : "/pessoal/cartoes/{$item['cartao_id']}/faturas/" . $item['fatura']->format('Y-m') . ($item['paga'] ? '' : '/pagar'),
        TipoRecorrencia::Aplicacao => $item['investimento_id'] === null ? null
            : ($item['paga'] ? "/pessoal/investimentos/{$item['investimento_id']}" : '/pessoal/investimentos/movimentar/aplicar?investimento=' . $item['investimento_id']),
        default => $item['paga']
            ? ($item['categoria_id'] === null ? null : "/pessoal/movimentacoes?categoria={$item['categoria_id']}&periodo=" . $mes->format('Y-m'))
            : '/pessoal/lancar?recorrencia=' . $item['id'],
    };
};
// Já sai escapado do build().
$corrigir = fn(array $item): string => $this->Url->build("/pessoal/contas-fixas/{$item['id']}/editar?volta=/pessoal");
$descricao = function (array $item) use ($data): array {
    if ($item['origem'] === 'mao') {
        return ['Marcada à mão em ' . $data($item['quando']), ''];
    }
    if ($item['origem'] === 'nada') {
        return ['Sem compras no mês', 'checklist__desc--auto'];
    }
    if ($item['paga']) {
        return [match ($item['tipo']) {
            TipoRecorrencia::Fatura => 'Fatura paga em ',
            TipoRecorrencia::Aplicacao => 'Aplicada em ',
            default => 'Lançada em ',
        } . $data($item['quando']), 'checklist__desc--auto'];
    }
    // Cobrada no cartão, entra sozinha na fatura; a que passou do dia foi desfeita.
    if ($item['conta_tipo'] === 'cartao' && $item['tipo'] !== TipoRecorrencia::Fatura) {
        return [($item['vencida'] ? 'Fora da fatura, era de ' : 'Entra sozinha na fatura em ') . $data($item['vence_em']), $item['vencida'] ? 'checklist__desc--atrasada' : ''];
    }
    $texto = $item['vencida']
        ? 'Venceu em '
        : ($item['tipo'] === TipoRecorrencia::Aplicacao ? 'Aplicar até ' : 'Vence em ');

    return [$texto . $data($item['vence_em']), $item['vencida'] ? 'checklist__desc--atrasada' : ''];
};

$linhaDaConta = function (array $item) use ($moeda, $endereco, $descricao, $corrigir): string {
    [$texto, $classe] = $descricao($item);
    $onde = ChecklistDoMes::onde($item['conta'], $item['conta_tipo']);
    $complemento = !$item['paga'] && $onde !== null ? '<span class="checklist__longo">' . h(", $onde") . '</span>' : '';
    $caixa = '<span class="checklist__caixa">' . ($item['paga'] ? $this->element('icone', ['nome' => 'check']) : '') . '</span>';
    // A caixa leva o nome do item; o aria-checked diz se está marcada. A marcada pelo sistema
    // fica travada, mas recebe o foco, para o teclado e o leitor de tela chegarem até ela.
    if (in_array($item['origem'], ['lancamento', 'nada'], true)) {
        $marca = '<span class="checklist__marca" role="checkbox" aria-checked="true" aria-disabled="true" tabindex="0" aria-label="'
            . h($item['nome']) . '">' . $caixa . '</span>';
    } elseif (!ChecklistDoMes::temCaixa($item)) {
        // Cai no cartão: sem caixa, porque entra sozinha na fatura.
        $marca = '<span class="checklist__marca checklist__marca--cartao" aria-hidden="true">' . $this->element('icone', ['nome' => 'credit-card']) . '</span>';
    } else {
        $marca = $this->Form->create(null, ['url' => "/pessoal/contas-fixas/{$item['id']}/" . ($item['paga'] ? 'desmarcar' : 'marcar'), 'class' => 'checklist__form'])
            . '<button type="submit" class="checklist__marca" role="checkbox" aria-checked="' . ($item['paga'] ? 'true' : 'false') . '" aria-label="'
            . h($item['nome']) . '">' . $caixa . '</button>'
            . $this->Form->end();
    }
    $conteudo = '<span class="checklist__texto"><span class="checklist__nome">' . h($item['nome']) . '</span>'
        . '<span class="checklist__desc ' . $classe . '">' . h($texto) . $complemento . '</span></span>'
        . '<span class="checklist__valor">' . h($moeda($item['valor'])) . '</span>';
    $url = $endereco($item);
    $abrir = $url === null
        ? '<span class="checklist__abrir">' . $conteudo . '</span>'
        : '<a class="checklist__abrir" href="' . $this->Url->build($url) . '">' . $conteudo . $this->element('icone', ['nome' => 'caret-right']) . '</a>';
    // O valor da fatura vem das compras: não se corrige no cadastro.
    if (!$item['paga'] && $item['tipo'] !== TipoRecorrencia::Fatura) {
        $abrir .= '<a class="checklist__corrigir" href="' . $corrigir($item) . '" aria-label="' . h('Corrigir ' . $item['nome']) . '">'
            . $this->element('icone', ['nome' => 'pencil-simple']) . '</a>';
    }

    return '<li class="checklist__item' . ($item['paga'] ? ' checklist__item--paga' : '') . '">' . $marca . $abrir . '</li>';
};

$abertas = array_filter($checklist['contas'], fn(array $item): bool => !$item['paga']);
$pagas = array_filter($checklist['contas'], fn(array $item): bool => $item['paga']);
?>
<div class="checklist">
    <?php if ($checklist['contas'] !== []) : ?>
    <section class="checklist__painel" aria-labelledby="contas-fixas-titulo">
        <div class="checklist__cabecalho">
            <div>
                <h2 class="checklist__titulo" id="contas-fixas-titulo">Contas fixas</h2>
                <p class="checklist__sub">Marca sozinha quando o pagamento do mês é lançado</p>
            </div>
            <a class="checklist__link" href="<?= $this->Url->build('/pessoal/contas-fixas') ?>">Configurar</a>
        </div>
        <div class="checklist__progresso">
            <p class="checklist__numeros">
                <span><strong><?= h($checklist['pagas'] . ' de ' . $checklist['total']) ?></strong> pagas</span>
                <span>Falta pagar <strong><?= h($moeda($checklist['falta'])) ?></strong><?php if ($checklist['guardar'] > 0) : ?> e guardar <strong><?= h($moeda($checklist['guardar'])) ?></strong><?php endif; ?></span>
            </p>
            <?= $this->element('Financeiro.graficos/medidor', ['valor' => $checklist['pagas'], 'total' => $checklist['total'], 'cor' => 'tranquilo', 'tamanho' => 'normal']) ?>
        </div>
        <?php if ($abertas !== []) : ?>
        <h3 class="checklist__grupo">A pagar</h3>
        <ul class="checklist__lista"><?= implode('', array_map($linhaDaConta, $abertas)) ?></ul>
        <?php endif; ?>
        <?php if ($pagas !== []) : ?>
        <h3 class="checklist__grupo">Pagas</h3>
        <ul class="checklist__lista"><?= implode('', array_map($linhaDaConta, $pagas)) ?></ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($checklist['assinaturas'] !== []) : ?>
    <section class="checklist__painel" aria-labelledby="assinaturas-titulo">
        <div class="checklist__cabecalho">
            <div>
                <h2 class="checklist__titulo" id="assinaturas-titulo">Assinaturas</h2>
                <p class="checklist__sub">As do cartão entram sozinhas na fatura. As da conta marcam quando você lança.</p>
            </div>
            <?php if ($checklist['contas'] === []) : ?>
            <a class="checklist__link" href="<?= $this->Url->build('/pessoal/contas-fixas') ?>">Configurar</a>
            <?php endif; ?>
        </div>
        <ul class="checklist__lista">
            <?php foreach ($checklist['assinaturas'] as $item) : ?>
                <?php $onde = ChecklistDoMes::onde($item['conta'], $item['conta_tipo']); ?>
            <li class="checklist__item">
                <a class="checklist__abrir" href="<?= $corrigir($item) ?>">
                    <?php if ($item['cor'] !== null) : ?>
                    <span class="linha__icone linha__icone--<?= h($item['cor']) ?>"><?= $this->element('icone', ['nome' => $item['icone'] ?? 'tag', 'preenchido' => true]) ?></span>
                    <?php endif; ?>
                    <span class="checklist__texto">
                        <span class="checklist__nome"><?= h($item['nome']) ?></span>
                        <span class="checklist__desc"><?= h('Todo dia ' . $item['dia'] . ($onde === null ? '' : ", $onde")) ?></span>
                    </span>
                    <span class="checklist__lado">
                        <span class="checklist__valor"><?= h($moeda($item['valor'])) ?></span>
                        <span class="situacao situacao--<?= $item['paga'] ? 'paga' : 'futura' ?>"><?= $item['paga'] ? 'Cobrada' : 'A cobrar' ?></span>
                    </span>
                    <?= $this->element('icone', ['nome' => 'caret-right']) ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
        <p class="checklist__rodape"><span>Por mês</span><strong><?= h($moeda($checklist['mensal'])) ?></strong></p>
        <p class="checklist__rodape"><span><?= h("Já cobrado em $nomeDoMes") ?></span><strong><?= h($moeda($checklist['cobrado'])) ?></strong></p>
    </section>
    <?php endif; ?>
</div>
