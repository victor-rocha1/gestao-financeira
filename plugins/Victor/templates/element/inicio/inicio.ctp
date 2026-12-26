<?php
/**
 * Início do Pessoal (HU-35; Figma: Co-dashboard, Co-dashboard-faturas-abertas e as variações
 * Co-estado-*). É um elemento para o Lançar poder abrir por cima dele (D3). Primeiro o mês: o
 * dinheiro disponível com a composição, receitas, despesas e o que falta pagar, os gastos, cada
 * cartão e cada banco, os próximos vencimentos, "Onde mais gastei" e o checklist (HU-31). Depois,
 * separado, os investimentos, o patrimônio e o que já está comprometido nos próximos meses.
 *
 * Só o dinheiro do Victor: o de outras pessoas aparece nos detalhes de cada conta (24/12/2026).
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $inicio O `DadosDoInicio::dadosDoInicio()`.
 * @var bool $valoresOcultos Os valores viram "R$ ••••" (HU-37).
 */
use App\Apoio\Formatador;
use App\Apoio\Mascara;
use Cake\Utility\Text;
use Financeiro\Enum\Banco;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Service\PosicaoDeAbertura;


if (!empty($inicio['abertura'])) {
    echo $this->element('estado_vazio', [
        'titulo' => $inicio['comecou'] ? 'Falta terminar a Abertura' : 'Comece pela Abertura',
        'texto' => $inicio['comecou']
            ? 'Você parou no passo ' . $inicio['passo'] . ' de ' . PosicaoDeAbertura::PASSOS . '. O que já preencheu está guardado.'
            : 'São ' . PosicaoDeAbertura::PASSOS . ' passos numa tela só: contas, cartões e investimentos, com quanto tinha em 31 de dezembro de 2026, e depois as contas fixas e os tetos de gasto.',
        'acao' => $this->element('botao', ['texto' => $inicio['comecou'] ? 'Continuar a Abertura' : 'Fazer a Abertura', 'icone' => 'flag', 'url' => '/pessoal/abertura']),
    ]);

    return;
}
if (!empty($inicio['erro'])) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Não foi possível carregar os dados',
        'texto' => 'Confira a internet. Nada do que você lançou foi perdido.',
        'acao' => $this->element('botao', ['texto' => 'Tentar de novo', 'icone' => 'arrow-clockwise', 'url' => '/pessoal']),
    ]);

    return;
}

/** @var \Cake\I18n\Date $hoje */
$hoje = $inicio['hoje'];
$livre = $inicio['livre'];
$gastos = $inicio['gastos'];
$ocultos = !empty($valoresOcultos);
$moeda = fn(int $centavos): string => Mascara::moeda($centavos, $ocultos);
$comSinal = fn(int $centavos): string => ($centavos < 0 ? '− ' : '') . $moeda(abs($centavos));
$menos = fn(int $centavos): string => '− ' . $moeda($centavos);
$nomeDoMes = fn($data): string => Formatador::nomeDoMes($data);
$mesDeHoje = $nomeDoMes($hoje);
$link = fn(string $texto, string $url): string => '<a class="botao botao--discreto" href="' . $this->Url->build($url) . '">' . h($texto) . '</a>';
$juntar = function (array $nomes): string {
    $ultimo = array_pop($nomes);

    return $nomes === [] ? (string)$ultimo : implode(', ', $nomes) . ' e ' . $ultimo;
};
$icone = fn(?string $nome, string $cor): string => '<span class="cartao-painel__icone cartao-painel__icone--' . h($cor) . '">'
    . $this->element('icone', ['nome' => $nome ?? 'tag', 'preenchido' => true]) . '</span>';
// Os números do mês, com o ícone, o rótulo, o valor e a nota.
$componentes = function (array $itens) use ($moeda): string {
    $lista = '';
    foreach ($itens as [$desenho, $tipo, $rotulo, $valorDoItem, $nota, $cor]) {
        $lista .= '<li class="inicio__componente"><span class="inicio__icone inicio__icone--' . $tipo . '" aria-hidden="true">' . $this->element('icone', ['nome' => $desenho, 'preenchido' => true]) . '</span>'
            . '<span><span class="inicio__rotulo inicio__rotulo--forte">' . h($rotulo) . '</span>'
            . '<span class="inicio__valor' . ($cor === null ? '' : " valor--$cor") . '">' . h($moeda($valorDoItem)) . '</span>'
            . '<span class="inicio__rotulo">' . h($nota) . '</span></span></li>';
    }

    return '<ul class="inicio__composicao">' . $lista . '</ul>';
};

// O dinheiro disponível no mês (D1).
$prazo = $livre['quinto_dia_util']
    ? sprintf('até o 5º dia útil de %s (%d)', $nomeDoMes($livre['ate']), $livre['ate']->day)
    : 'até o fim de ' . $mesDeHoje;
$negativo = $livre['livre'] < 0;
$quadro = $this->element('Financeiro.valores/valor_livre', ['livre' => $livre['livre']]);
$quadro .= '<p class="inicio__ajuda">' . h($negativo
    ? sprintf('Os compromissos passam dos %s que você tem nas contas.', $comSinal($livre['recursos']))
    : sprintf('É o que você ainda pode gastar: os %s que tem nas contas%s.', $moeda($livre['recursos']), $livre['livre'] === $livre['recursos'] ? '' : ' menos o que já tem destino')) . '</p>';

$legenda = [];
foreach ($livre['faturas'] as $fatura) {
    $meses = array_map(fn(array $item): string => $nomeDoMes($item['mes']), $fatura['faturas']);
    $cor = Banco::cor($fatura['banco']);
    $detalhe = '';
    foreach ($fatura['faturas'] as $item) {
        $situacao = $item['situacao'] === 'aberta' ? 'Em aberto' : FaturasDoCartao::rotulo($item['situacao']);
        $detalhe .= $this->element('linha', [
            'titulo' => $fatura['nome'] . ', fatura de ' . $nomeDoMes($item['mes']),
            'descricao' => $situacao . ', ' . FaturasDoCartao::vencimento($item['situacao']) . ' ' . $item['vence_em']->day . ' de ' . $nomeDoMes($item['vence_em']),
            'icone' => 'credit-card',
            'valor' => $moeda($item['falta']),
            'url' => '/pessoal/cartoes/' . $fatura['cartao_id'] . '/faturas/' . $item['mes']->format('Y-m'),
        ]);
    }
    $legenda[] = [
        'rotulo' => 'Faturas ' . $fatura['nome'],
        'valor' => $fatura['total'],
        'nota' => $juntar(array_values(array_unique($meses))),
        'cor' => $cor,
        'detalhe' => '<p class="inicio__detalhe-titulo">O que entra nas faturas</p>' . $detalhe,
    ];
}
if ($livre['pendentes'] > 0) {
    $legenda[] = ['rotulo' => 'Contas', 'valor' => $livre['pendentes'], 'nota' => 'ainda não pagas', 'cor' => 'pendentes', 'detalhe' => null];
}
if ($livre['guardar'] > 0) {
    $legenda[] = ['rotulo' => 'Para guardar', 'valor' => $livre['guardar'], 'nota' => 'nos investimentos, este mês', 'cor' => 'investimento', 'detalhe' => null];
}
if ($livre['reservas']['total'] > 0) {
    $legenda[] = ['rotulo' => 'Reservado', 'valor' => $livre['reservas']['total'], 'nota' => mb_strtolower($juntar($livre['reservas']['nomes'])), 'cor' => 'reservas', 'detalhe' => null];
}
// O que já saiu da conta, por categoria. A compra no cartão está na fatura, não aqui.
$jaSaiu = array_values(array_filter($gastos['categoriasDaConta'], fn(array $item): bool => $item['valor'] > 0));
// O investido também saiu da conta, mas não é gasto: em amarelo, com o total à parte.
if ($gastos['investido'] > 0) {
    $jaSaiu[] = ['nome' => 'Investimentos', 'valor' => $gastos['investido'], 'icone' => 'piggy-bank', 'cor' => 'investimento'];
}
// O disponível vem primeiro, e as outras partes da maior para a menor, na barra e na legenda.
$ordem = fn(array $a, array $b): int => [$a['cor'] !== 'principal', $b['valor']] <=> [$b['cor'] !== 'principal', $a['valor']];
if ($livre['livre'] > 0 && ($legenda !== [] || $jaSaiu !== [])) {
    array_unshift($legenda, ['rotulo' => 'Disponível', 'valor' => $livre['livre'], 'nota' => 'para gastar', 'cor' => 'principal', 'detalhe' => null]);
}
if ($legenda !== []) {
    usort($legenda, $ordem);
    $quadro .= '<p class="inicio__rotulo inicio__rotulo--forte">' . h($negativo ? 'Já tem destino' : 'Nas contas: ' . $moeda($livre['recursos'])) . '</p>'
        . $this->element('Financeiro.graficos/barra_dividida', ['partes' => $legenda, 'tamanho' => 'grande'])
        . '<ul class="inicio__legenda">';
    foreach ($legenda as $item) {
        $texto = '<span class="chave chave--' . h($item['cor']) . '" aria-hidden="true"></span>'
            . '<span class="inicio__item"><span class="inicio__rotulo">' . h($item['rotulo']) . '</span>'
            . '<strong>' . h($item['cor'] === 'principal' ? $moeda($item['valor']) : $menos($item['valor'])) . '</strong>'
            . '<span class="inicio__rotulo">' . h($item['nota']) . '</span></span>';
        $quadro .= $item['detalhe'] === null
            ? '<li class="inicio__parte">' . $texto . '</li>'
            : '<li class="inicio__parte"><details class="inicio__detalhe"><summary class="inicio__resumo">' . $texto . '</summary>'
                . '<div class="inicio__faturas">' . $item['detalhe'] . '</div></details></li>';
    }
    $quadro .= '</ul>';
}
if ($jaSaiu !== []) {
    usort($jaSaiu, $ordem);
    $quadro .= '<p class="inicio__rotulo inicio__rotulo--forte">'
        . h(sprintf('Já saiu da conta em %s: %s, sem contar o cartão', $mesDeHoje, $moeda($gastos['conta']) . ($gastos['investido'] > 0 ? ' em gastos e ' . $moeda($gastos['investido']) . ' investidos' : ''))) . '</p>'
        . $this->element('Financeiro.graficos/barra_dividida', ['partes' => $jaSaiu])
        . '<ul class="inicio__legenda inicio__legenda--gastos">';
    foreach ($jaSaiu as $item) {
        $quadro .= '<li class="inicio__parte">' . $icone($item['icone'], $item['cor'])
            . '<span class="inicio__item"><span class="inicio__rotulo">' . h($item['nome']) . '</span><strong>' . h($moeda($item['valor'])) . '</strong></span></li>';
    }
    $quadro .= '</ul>';
}
// O que ele poderia achar que está somado.
$fora = array_values(array_filter([
    $inicio['cartoes'] === [] ? null : 'o limite do cartão',
    $inicio['investimentos']['itens'] === [] ? null : 'o que está investido',
]));
$quadro .= '<p class="inicio__rotulo">' . h(($negativo ? 'A conta vai ' : 'Precisa durar ') . $prazo . '.'
    . ($fora === [] ? '' : ' ' . Text::toList(['O' . substr($fora[0], 1), ...array_slice($fora, 1)], 'e') . (count($fora) > 1 ? ' não entram.' : ' não entra.'))) . '</p>';
$this->start('acoes');
echo $this->element('olho', ['ocultos' => $ocultos, 'url' => '/pessoal/configuracoes/valores']);
$this->end();
?>
<div class="inicio">
    <?php if ($inicio['passoDaAbertura'] !== null) : ?>
        <?= $this->element('aviso_fixo', [
            'tipo' => 'atencao',
            'titulo' => 'Falta terminar a Abertura',
            'texto' => 'Você parou no passo ' . $inicio['passoDaAbertura'] . ' de ' . PosicaoDeAbertura::PASSOS . '. Até lá, os números abaixo podem estar incompletos.',
            'link' => $link('Continuar a Abertura', '/pessoal/abertura'),
        ]) ?>
    <?php endif; ?>
    <?= $this->element('Financeiro.avisos/aviso_da_copia', ['problemaDaCopia' => $inicio['problemaDaCopia'], 'configuracoes' => '/pessoal/configuracoes']) ?>
    <?= $this->element('Financeiro.avisos/avisos_de_vencimento', ['avisos' => $inicio['avisos'], 'hoje' => $hoje, 'lista' => '/pessoal/contas-a-pagar']) ?>
    <?= $this->element('secao', [
        'id' => 'livre',
        'titulo' => ($negativo ? 'Faltam para fechar ' : 'Disponível para usar em ') . $mesDeHoje,
        'conteudo' => $quadro,
    ]) ?>
    <?= $this->element('secao', [
        'id' => 'mes',
        'titulo' => 'O mês de ' . $mesDeHoje,
        'conteudo' => $componentes([
            ['arrow-up', 'pago', 'Receitas', $gastos['receitas'], 'O que você recebeu no mês', 'entrada'],
            ['arrow-down', 'saida', 'Despesas', $gastos['total'], 'O que você gastou, na conta e no cartão', 'saida'],
            ...($gastos['investido'] === 0 ? [] : [$gastos['investido'] > 0
                ? ['piggy-bank', 'investido', 'Investido', $gastos['investido'], 'O que você guardou, já sem o que resgatou. Não é despesa', 'aplicacao']
                : ['piggy-bank', 'investido', 'Resgatado', -$gastos['investido'], 'O que voltou dos investimentos, a mais do que guardou', 'aplicacao']]),
            ['receipt', 'pendente', 'Falta pagar', $inicio['falta'], 'Contas, assinaturas e faturas até o fim do mês, já fora do disponível', null],
        ]),
        'complemento' => $link('Ver contas a pagar', '/pessoal/contas-a-pagar'),
    ]) ?>

    <?php if ($gastos['vazio']) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nada lançado em ' . $mesDeHoje,
            'texto' => 'Receitas, despesas e compras aparecem aqui.',
            'acao' => $this->element('botao', ['texto' => 'Lançar a primeira', 'icone' => 'plus', 'url' => '/pessoal/lancar']),
        ]) ?>
    <?php else : ?>
        <?php
        // Os gastos do mês (D2).
        $corpo = '<div class="inicio__total"><div class="inicio__conta"><p class="inicio__valor valor--saida">' . h($moeda($gastos['total'])) . '</p>';
        if ($gastos['orcamento'] !== null) {
            $faixa = $gastos['orcamento']['faixa'];
            $corpo .= '<p class="inicio__rotulo">' . h(sprintf('Nas categorias com teto: %s de %s (%d%%)', $moeda($gastos['orcamento']['gasto']), $moeda($gastos['orcamento']['limite']), $gastos['orcamento']['porcentagem'])) . '</p></div>'
                . '<span class="faixa faixa--' . h($faixa->value) . '">' . h($faixa->rotulo()) . '</span></div>'
                . $this->element('Financeiro.graficos/medidor', ['valor' => $gastos['orcamento']['gasto'], 'total' => $gastos['orcamento']['limite'], 'cor' => $faixa->value, 'tamanho' => 'grande']);
        } else {
            $corpo .= '</div></div>';
        }
        $cartoesDoMes = array_sum(array_column($gastos['cartoes'], 'valor'));
        $nomesDosCartoes = array_column($gastos['cartoes'], 'nome');
        $corpo .= $componentes([
            ['check-circle', 'pago', 'Já pago da conta', $gastos['conta'], 'Saiu do saldo', 'saida'],
            ['credit-card', 'cartao', 'No cartão de crédito', $cartoesDoMes, $nomesDosCartoes === [] ? 'Nenhuma compra' : 'Compras no ' . $juntar($nomesDosCartoes), 'saida'],
        ]) . '<p class="inicio__rotulo">Compra no crédito conta uma vez, no mês da compra. Pagar a fatura não soma de novo.</p>';
        echo $this->element('secao', [
            'id' => 'gastos',
            'titulo' => 'Seus gastos em ' . $mesDeHoje,
            'conteudo' => $corpo,
            'complemento' => $link('Ver orçamento', '/pessoal/orcamento'),
        ]);
        ?>

        <?php if ($inicio['cartoes'] !== [] || $inicio['bancos'] !== []) : ?>
            <div class="inicio__paineis">
                <?php foreach ($inicio['cartoes'] as $item) : ?>
                    <?php
                    $cartao = $item['cartao'];
                    $corpo = '<a class="inicio__cabeca" href="' . $this->Url->build('/pessoal/cartoes/' . $cartao->id) . '">'
                        . $this->element('Financeiro.cartoes/arte_cartao', ['banco' => $cartao->conta?->banco, 'marca' => $cartao->conta?->banco ?? $item['nome'], 'tamanho' => 'pequena'])
                        . '<span class="inicio__conta"><span class="inicio__nome">' . h($item['nome']) . '</span><span class="inicio__rotulo">Crédito</span></span>'
                        . '<span class="inicio__direita"><span class="inicio__valor">' . h($moeda($item['compras'])) . '</span>'
                        . '<span class="inicio__rotulo">em compras em ' . h($mesDeHoje) . '</span></span></a>';
                    if ($item['categorias'] !== []) {
                        $corpo .= '<p class="inicio__rotulo inicio__rotulo--forte">Por categoria</p><ul class="inicio__lista">';
                        foreach ($item['categorias'] as $categoria) {
                            $corpo .= '<li>' . $icone($categoria['icone'], $categoria['cor']) . '<span class="inicio__conta">' . h($categoria['nome']) . '</span><strong>' . h($moeda($categoria['total'])) . '</strong></li>';
                        }
                        $corpo .= '</ul>';
                    }
                    $corpo .= '<ul class="inicio__lista inicio__lista--faturas">';
                    foreach ($item['faturas'] as $fatura) {
                        $corpo .= '<li><a href="' . $this->Url->build('/pessoal/cartoes/' . $cartao->id . '/faturas/' . $fatura['mes']->format('Y-m')) . '">'
                            . '<span class="inicio__conta"><span class="inicio__rotulo">' . h(sprintf('Fatura de %s, %s %d de %s', $nomeDoMes($fatura['mes']), FaturasDoCartao::vencimento($fatura['situacao']), $fatura['vence_em']->day, $nomeDoMes($fatura['vence_em']))) . '</span>'
                            . '<strong>' . h($moeda($fatura['situacao'] === 'aberta' ? $fatura['total'] : $fatura['falta'])) . '</strong></span>'
                            . $this->element('cartoes/situacao_fatura', ['situacao' => $fatura['situacao']]) . '</a></li>';
                    }
                    $corpo .= '</ul>';
                    ?>
                    <section class="secao inicio__painel" aria-label="<?= h('Cartão ' . $item['nome']) ?>"><?= $corpo ?></section>
                <?php endforeach; ?>

                <?php foreach ($inicio['bancos'] as $banco) : ?>
                    <?php
                    $conta = $banco['conta'];
                    $nome = preg_replace('/^Conta\s+/u', '', (string)$conta->nome);
                    $corpo = '<a class="inicio__cabeca" href="' . $this->Url->build('/pessoal/contas-bancarias/' . $conta->id . '/extrato') . '">'
                        . $this->element('Financeiro.cartoes/arte_cartao', ['banco' => $conta->banco, 'marca' => $conta->banco ?? $nome, 'tamanho' => 'pequena'])
                        . '<span class="inicio__conta"><span class="inicio__nome">' . h($nome) . '</span><span class="inicio__rotulo">Entradas e retiradas</span></span>'
                        . '<span class="inicio__direita"><span class="inicio__valor">' . h($comSinal($banco['saldo'])) . '</span>'
                        . '<span class="inicio__rotulo">na conta</span></span></a>'
                        . '<dl class="inicio__movimento">'
                        . '<div><dt class="inicio__rotulo">Entrou em ' . h($mesDeHoje) . '</dt><dd class="valor--entrada">' . h('+ ' . $moeda($banco['entrou'])) . '</dd></div>'
                        . '<div><dt class="inicio__rotulo">Saiu em ' . h($mesDeHoje) . '</dt><dd class="valor--saida">' . h($menos($banco['saiu'])) . '</dd></div></dl>'
                        . ($banco['investido'] > 0 ? '<p class="inicio__rotulo">' . h('Mais ' . $moeda($banco['investido']) . ' investidos neste banco.') . '</p>' : '');
                    ?>
                    <section class="secao inicio__painel" aria-label="<?= h($nome) ?>"><?= $corpo ?></section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="inicio__duas">
        <?php
        // Próximos vencimentos.
        $lista = '';
        foreach ($inicio['proximos'] as $item) {
            $dias = (int)$hoje->diffInDays($item['vence_em'], false);
            $quando = match (true) {
                $dias < 0 => sprintf('Venceu há %d %s', -$dias, $dias === -1 ? 'dia' : 'dias'),
                $dias === 0 => 'Hoje',
                $dias === 1 => 'Amanhã',
                default => sprintf('Em %d dias', $dias),
            };
            $fatura = isset($item['cartao_id']);
            if ($fatura) {
                $quando = ($item['situacao'] ?? null) === 'aberta' ? $quando : 'Fechada, ' . mb_strtolower(str_replace('Em ', 'vence em ', $quando));
            }
            if (($item['no_cartao'] ?? null) !== null) {
                $quando = $dias > 0 ? 'Entra sozinha na fatura ' . mb_strtolower($quando) : 'Fora da fatura do cartão';
            }
            $lista .= '<li><a class="inicio__vencimento' . ($dias < 0 ? ' inicio__vencimento--atrasado' : '') . '" href="' . $this->Url->build($fatura
                ? '/pessoal/cartoes/' . $item['cartao_id'] . '/faturas/' . $item['competencia']->format('Y-m') . '/pagar'
                : ContasAPagarDoMes::caminhoDoPagar('/pessoal/contas-a-pagar', $item, $hoje)) . '">'
                . '<span class="inicio__data" aria-hidden="true"><strong>' . h((string)$item['vence_em']->day) . '</strong>' . h(mb_substr($nomeDoMes($item['vence_em']), 0, 3)) . '</span>'
                . '<span class="inicio__conta"><span class="inicio__nome inicio__nome--parte">' . h($item['nome']) . '</span>'
                . '<span class="inicio__rotulo' . ($dias < 0 ? ' inicio__rotulo--erro' : '') . '">' . h($quando) . '</span></span>'
                . '<strong>' . h($moeda((int)$item['valor'])) . '</strong>' . $this->element('icone', ['nome' => 'caret-right']) . '</a></li>';
        }
        echo $this->element('secao', [
            'id' => 'proximos',
            'titulo' => 'Próximos vencimentos',
            'conteudo' => $lista === '' ? '<p class="inicio__rotulo">Nada a pagar até o fim do mês.</p>' : '<ul class="inicio__vencimentos">' . $lista . '</ul>',
            'complemento' => $link('Ver contas a pagar', '/pessoal/contas-a-pagar'),
        ]);

        // Onde mais gastei.
        $lista = '';
        $maior = max([1, ...array_column($inicio['categorias'], 'gasto'), ...array_column($gastos['investimentos'], 'valor')]);
        foreach ($inicio['categorias'] as $item) {
            $porcentagem = $item['porcentagem'] === null ? '' : $item['porcentagem'] . '%' . match ($item['faixa']?->value) {
                'atencao' => ', atenção',
                'critico' => ', crítico',
                default => '',
            };
            $lista .= '<li class="inicio__categoria"><span class="inicio__linha">' . $icone($item['icone'], $item['cor']) . '<span class="inicio__conta">' . h($item['nome']) . '</span>'
                . '<span class="inicio__rotulo">' . h($porcentagem) . '</span><strong>' . h($moeda($item['gasto'])) . '</strong></span>'
                . $this->element('Financeiro.graficos/medidor', [
                    'valor' => $item['gasto'],
                    'total' => $item['limite'] ?? $maior,
                    // Com teto, a faixa dele; sem teto, a cor da categoria, como nos Relatórios.
                    'cor' => $item['faixa']?->value ?? $item['cor'],
                    'tamanho' => 'normal',
                ]) . '</li>';
        }
        $corpo = $lista === '' ? '<p class="inicio__rotulo">Nenhum gasto em ' . h($mesDeHoje) . '.</p>' : '<ul class="inicio__categorias">' . $lista . '</ul>';
        if ($gastos['investimentos'] !== []) {
            // Separado: o dinheiro investido teve destino, mas não é gasto.
            $corpo .= '<p class="inicio__rotulo inicio__rotulo--forte">' . h('Investido em ' . $mesDeHoje . ': ' . $comSinal($gastos['investido'])) . '</p><ul class="inicio__categorias">';
            foreach ($gastos['investimentos'] as $item) {
                $corpo .= '<li class="inicio__categoria"><span class="inicio__linha">' . $icone('piggy-bank', 'investimento') . '<span class="inicio__conta">' . h($item['nome']) . '</span>'
                    . '<strong>' . h($comSinal($item['valor'])) . '</strong></span>'
                    . $this->element('Financeiro.graficos/medidor', ['valor' => $item['valor'], 'total' => $maior, 'cor' => 'investimento', 'tamanho' => 'normal']) . '</li>';
            }
            $corpo .= '</ul>';
        }
        echo $this->element('secao', [
            'id' => 'categorias',
            'titulo' => 'Onde mais gastei',
            'conteudo' => $corpo,
            'complemento' => $link('Ver orçamento', '/pessoal/orcamento'),
        ]);
        ?>
    </div>

    <?php if ($inicio['checklist'] !== null && ($inicio['checklist']['contas'] !== [] || $inicio['checklist']['assinaturas'] !== [])) : ?>
        <?= $this->element('inicio/checklist', ['checklist' => $inicio['checklist']]) ?>
    <?php else : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhuma conta fixa ainda',
            'texto' => 'Cadastre as contas que você paga todo mês e as assinaturas para conferir aqui o que já foi pago.',
            'acao' => $this->element('botao', ['texto' => 'Cadastrar contas fixas', 'icone' => 'plus', 'url' => '/pessoal/contas-fixas/nova']),
        ]) ?>
    <?php endif; ?>

    <?php if ($inicio['investimentos']['itens'] !== []) : ?>
        <?php
        // Os investimentos, separados do dinheiro do mês.
        $rendeu = fn(int $centavos): string => ($centavos < 0 ? '− ' : '+ ') . $moeda(abs($centavos));
        $corpo = $this->element('resumo', ['itens' => [
            ['rotulo' => 'Total investido', 'valor' => $moeda($inicio['investimentos']['total'])],
            ['rotulo' => 'Rendeu em ' . $mesDeHoje, 'valor' => $rendeu($inicio['investimentos']['rendeu']), 'cor' => $inicio['investimentos']['rendeu'] > 0 ? 'sucesso' : 'texto'],
        ]]);
        foreach ($inicio['investimentos']['itens'] as $item) {
            $corDaLinha = Banco::cor($item['banco']);
            $corpo .= $this->element('linha', [
                'titulo' => $item['nome'],
                'icone' => 'trend-up',
                'cor' => $corDaLinha === 'neutro' ? 'cinza' : $corDaLinha,
                'valor' => $moeda($item['saldo']),
                'complemento' => $item['rendeu'] === 0 ? null : $rendeu($item['rendeu']) . ' em ' . $mesDeHoje,
                'url' => '/pessoal/investimentos/' . $item['id'],
            ]);
        }
        echo $this->element('secao', [
            'id' => 'investimentos',
            'titulo' => 'Investimentos',
            'conteudo' => $corpo,
            'complemento' => $link('Ver investimentos', '/pessoal/investimentos'),
            'descricao' => 'Dinheiro guardado. Não entra no disponível do mês.',
        ]);
        ?>
    <?php endif; ?>

    <div class="inicio__duas">
        <?php
        // Patrimônio, com o gráfico de janeiro até hoje.
        $patrimonio = $inicio['patrimonio'];
        $corpo = '<p class="inicio__valor">' . h($comSinal($patrimonio['total'])) . '</p>'
            . $this->element('Financeiro.graficos/grafico_linha', [
                'pontos' => array_map(fn(array $mes): array => ['rotulo' => mb_substr($nomeDoMes($mes['mes']), 0, 3), 'valor' => $mes['valor']], $patrimonio['evolucao']),
                'descricao' => 'Patrimônio no fim de cada mês',
                'ocultos' => $ocultos,
            ])
            . '<dl class="inicio__movimento inicio__movimento--solto">';
        foreach ($patrimonio['partes'] as $parte) {
            $corpo .= '<div><dt class="inicio__rotulo">' . h($parte['nome']) . '</dt><dd>' . h($comSinal($parte['valor'])) . '</dd></div>';
        }
        $corpo .= '</dl>';
        echo $this->element('secao', ['id' => 'patrimonio', 'titulo' => 'Patrimônio', 'conteudo' => $corpo,
            'descricao' => 'Tudo o que você tem, com os investimentos, menos o que deve nos cartões. Não é dinheiro para gastar no mês.']);

        // Já comprometido nos próximos meses: as contas fixas e as parcelas de cada cartão nos próximos meses.
        $cartoesAdiante = [];
        foreach ($livre['adiante'] as $mes) {
            foreach ($mes['cartoes'] as $cartao) {
                $cartoesAdiante[$cartao['nome']] = true;
            }
        }
        $maior = max([1, ...array_column($livre['adiante'], 'total')]);
        $corpo = '<ul class="inicio__chaves"><li><span class="chave chave--pendentes" aria-hidden="true"></span>Contas fixas e assinaturas</li>';
        if ($cartoesAdiante !== []) {
            $corpo .= '<li><span class="chave chave--pendentes chave--previsto" aria-hidden="true"></span>' . h('Parcelas no ' . $juntar(array_keys($cartoesAdiante))) . '</li>';
        }
        $corpo .= '</ul><ol class="inicio__adiante">';
        foreach ($livre['adiante'] as $mes) {
            $parcelas = array_sum(array_column($mes['cartoes'], 'valor'));
            $leitura = sprintf('%s: %s, contas fixas %s e parcelas %s', $nomeDoMes($mes['mes']), $moeda($mes['total']), $moeda($mes['contas']), $moeda($parcelas));
            $altura = fn(int $valorDaParte): int => (int)round(100 * $valorDaParte / $maior);
            $corpo .= '<li class="inicio__mes" aria-label="' . h($leitura) . '">'
                . '<span class="inicio__soma" aria-hidden="true">' . h($ocultos ? Mascara::PONTOS : 'R$ ' . number_format(intdiv($mes['total'], 100), 0, ',', '.')) . '</span>'
                . '<svg class="inicio__coluna" viewBox="0 0 26 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">'
                . '<rect class="inicio__coluna-contas" x="0" y="' . (100 - $altura($mes['contas'])) . '" width="26" height="' . $altura($mes['contas']) . '"/>'
                . '<rect class="inicio__coluna-parcelas" x="0" y="' . (100 - $altura($mes['total'])) . '" width="26" height="' . $altura($parcelas) . '"/>'
                . '</svg><span class="inicio__rotulo" aria-hidden="true">' . h(mb_substr($nomeDoMes($mes['mes']), 0, 3)) . '</span></li>';
        }
        $corpo .= '</ol>';
        foreach ($livre['descontadas'] as $fatura) {
            $corpo .= '<p class="inicio__rotulo">' . h(sprintf('A fatura de %s do %s não está aqui: ela já foi descontada do disponível de %s.', $nomeDoMes($fatura['mes']), $fatura['nome'], $mesDeHoje)) . '</p>';
        }
        echo $this->element('secao', ['id' => 'adiante', 'titulo' => 'Já comprometido nos próximos meses', 'conteudo' => $corpo,
            'descricao' => 'O que você já sabe que vai pagar em cada mês. Não muda o disponível de ' . $mesDeHoje . '.']);
        ?>
    </div>
</div>
