<?php
/**
 * Início do Pessoal (HU-35; Figma: Co-dashboard, Co-dashboard-faturas-abertas e as variações
 * Co-estado-*). É um elemento para o Lançar poder abrir por cima dele (D3). Blocos: o dinheiro
 * livre com a composição, os gastos do mês, cada cartão e cada banco, os próximos vencimentos,
 * "Onde mais gastei", o patrimônio, o "Comprometido adiante" e o checklist (HU-31).
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $inicio O `DadosDoInicio::dadosDoInicio()`.
 * @var bool $valoresOcultos Os valores viram "R$ ••••" (HU-37).
 */
use App\Apoio\Formatador;
use App\Apoio\Mascara;
use Financeiro\Enum\Banco;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\FaturasDoCartao;

$botao = fn(array $dados): string => $this->element('botao', $dados + [
    'variacao' => 'principal',
    'icone' => null,
    'imagem' => null,
    'tipo' => 'button',
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);

if (!empty($inicio['abertura'])) {
    echo $this->element('estado_vazio', [
        'titulo' => $inicio['comecou'] ? 'Falta terminar a Abertura' : 'Comece pela Abertura',
        'texto' => $inicio['comecou']
            ? 'Você parou no passo ' . $inicio['passo'] . ' de 7. O que já preencheu está guardado.'
            : 'São 7 passos numa tela só: contas, cartões, investimentos e contas fixas, com quanto tinha em 31 de dezembro de 2026.',
        'acao' => $botao(['texto' => $inicio['comecou'] ? 'Continuar a Abertura' : 'Fazer a Abertura', 'icone' => 'flag', 'url' => '/pessoal/abertura']),
    ]);

    return;
}
if (!empty($inicio['erro'])) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Não foi possível carregar os dados',
        'texto' => 'Confira a internet. Nada do que você lançou foi perdido.',
        'acao' => $botao(['texto' => 'Tentar de novo', 'icone' => 'arrow-clockwise', 'url' => '/pessoal']),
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
$link = fn(string $texto, string $url): string => '<a class="botao botao--discreto" href="' . h($this->Url->build($url)) . '">' . h($texto) . '</a>';
$juntar = function (array $nomes): string {
    $ultimo = array_pop($nomes);

    return $nomes === [] ? (string)$ultimo : implode(', ', $nomes) . ' e ' . $ultimo;
};
$umaPessoa = $inicio['pessoas'] === 1;
$icone = fn(?string $nome, string $cor): string => '<span class="cartao-painel__icone cartao-painel__icone--' . h($cor) . '">'
    . $this->element('icone', ['nome' => $nome ?? 'tag', 'preenchido' => true]) . '</span>';
// O rendimento de cada aplicação: no primeiro painel do banco dela; o resto, num bloco à parte.
$rendimento = fn(array $item): string => '<p class="inicio__rendimento">' . $this->element('icone', ['nome' => 'trend-up']) . '<span>' . h($item['nome'] . ' rendeu em ' . $mesDeHoje) . '</span>'
    . '<strong class="' . ($item['valor'] < 0 ? 'inicio__saiu' : 'inicio__entrou') . '">' . h(($item['valor'] < 0 ? '− ' : '+ ') . $moeda(abs($item['valor']))) . '</strong></p>';
$rendimentosSoltos = $inicio['rendimentos'];

// Dinheiro livre (D1).
$prazo = $livre['quinto_dia_util']
    ? sprintf('até o 5º dia útil de %s (%d)', $nomeDoMes($livre['ate']), $livre['ate']->day)
    : 'até o fim de ' . $mesDeHoje;
$negativo = $livre['livre'] < 0;
$quadro = $this->element('Financeiro.valor_livre', ['livre' => $livre['livre']]);
$recursos = $livre['investimentos'] === [] ? 'das contas' : 'das contas e das aplicações disponíveis';
$quadro .= '<p class="inicio__ajuda">' . h($negativo
    ? sprintf('Os compromissos passam dos %s que há %s.', $moeda($livre['recursos']), $livre['investimentos'] === [] ? 'nas contas' : 'nas contas e nas aplicações disponíveis')
    : sprintf('É o que sobra dos %s %s depois de separar o que já tem destino%s', $moeda($livre['recursos']), $recursos, $livre['livre'] === $livre['recursos'] ? '.' : ':')) . '</p>';

$legenda = [];
foreach ($livre['faturas'] as $fatura) {
    $meses = array_map(fn(array $item): string => $nomeDoMes($item['mes']), $fatura['faturas']);
    $cor = Banco::cor($fatura['banco']);
    $detalhe = '';
    foreach ($fatura['faturas'] as $item) {
        $situacao = $item['situacao'] === 'aberta' ? 'Em aberto' : FaturasDoCartao::rotulo($item['situacao']);
        $detalhe .= $this->element('linha', [
            'titulo' => $fatura['nome'] . ', fatura de ' . $nomeDoMes($item['mes']),
            'descricao' => $situacao . ', vence em ' . $item['vence_em']->day . ' de ' . $nomeDoMes($item['vence_em']),
            'icone' => 'credit-card',
            'cor' => 'principal',
            'valor' => $moeda($item['falta']),
            'complemento' => null,
            'url' => '/pessoal/cartoes/' . $fatura['cartao_id'] . '/faturas/' . $item['mes']->format('Y-m'),
            'tipo' => null,
            'atributos' => [],
        ]);
    }
    $legenda[] = [
        'rotulo' => 'Faturas ' . $fatura['nome'],
        'valor' => $fatura['total'],
        'nota' => $juntar(array_values(array_unique($meses))),
        'cor' => $cor === 'principal' ? 'inter' : $cor,
        'detalhe' => '<p class="inicio__detalhe-titulo">O que entra nas faturas</p>' . $detalhe,
    ];
}
if ($livre['pendentes'] > 0) {
    $legenda[] = ['rotulo' => 'Contas', 'valor' => $livre['pendentes'], 'nota' => 'ainda não pagas', 'cor' => 'pendentes', 'detalhe' => null];
}
if ($livre['reservas']['total'] > 0) {
    $legenda[] = ['rotulo' => 'Reservado', 'valor' => $livre['reservas']['total'], 'nota' => mb_strtolower($juntar($livre['reservas']['nomes'])), 'cor' => 'reservas', 'detalhe' => null];
}
foreach ($livre['pessoas'] as $pessoa) {
    $legenda[] = [
        'rotulo' => $umaPessoa ? 'Da sua mãe' : 'De ' . $pessoa['nome'],
        'valor' => $pessoa['valor'],
        'nota' => 'guardado no ' . $juntar(array_map(fn(string $nome): string => preg_replace('/^Conta\s+/u', '', $nome), $pessoa['onde'])),
        'cor' => 'mae',
        'detalhe' => null,
    ];
}
if ($legenda !== []) {
    $quadro .= $this->element('Financeiro.barra_dividida', ['partes' => array_merge(
        [['valor' => max(0, $livre['livre']), 'cor' => 'principal']],
        array_map(fn(array $item): array => ['valor' => $item['valor'], 'cor' => $item['cor']], $legenda),
    ), 'tamanho' => 'grande']);
    $quadro .= '<ul class="inicio__legenda">';
    foreach ($legenda as $item) {
        $texto = '<span class="inicio__chave inicio__chave--' . h($item['cor']) . '" aria-hidden="true"></span>'
            . '<span class="inicio__item"><span class="inicio__rotulo">' . h($item['rotulo']) . '</span>'
            . '<strong>' . h($menos($item['valor'])) . '</strong>'
            . '<span class="inicio__rotulo">' . h($item['nota']) . '</span></span>';
        $quadro .= $item['detalhe'] === null
            ? '<li class="inicio__parte">' . $texto . '</li>'
            : '<li class="inicio__parte"><details class="inicio__detalhe"><summary class="inicio__resumo">' . $texto . '</summary>'
                . '<div class="inicio__faturas">' . $item['detalhe'] . '</div></details></li>';
    }
    $quadro .= '</ul>';
}
if ($livre['investimentos'] !== []) {
    $quadro .= '<p class="inicio__ajuda">' . h(sprintf(
        'Inclui %s de %s, %s.',
        $moeda(array_sum(array_column($livre['investimentos'], 'valor'))),
        $juntar(array_column($livre['investimentos'], 'nome')),
        count($livre['investimentos']) === 1 ? 'marcada como disponível' : 'marcadas como disponíveis',
    )) . '</p>';
}
$this->start('acoes');
echo $this->element('olho', ['ocultos' => $ocultos, 'url' => '/pessoal/configuracoes/valores']);
$this->end();
?>
<div class="inicio">
    <?php if ($inicio['passoDaAbertura'] !== null) : ?>
        <?= $this->element('aviso_fixo', [
            'tipo' => 'atencao',
            'titulo' => 'Falta terminar a Abertura',
            'texto' => 'Você parou no passo ' . $inicio['passoDaAbertura'] . ' de 7. Até lá, os números abaixo podem estar incompletos.',
            'link' => $link('Continuar a Abertura', '/pessoal/abertura'),
        ]) ?>
    <?php endif; ?>
    <?= $this->element('Financeiro.aviso_da_copia', ['problemaDaCopia' => $inicio['problemaDaCopia'], 'configuracoes' => '/pessoal/configuracoes']) ?>
    <?= $this->element('Financeiro.avisos_de_vencimento', ['avisos' => $inicio['avisos'], 'hoje' => $hoje, 'lista' => '/pessoal/contas-a-pagar']) ?>
    <?= $this->element('secao', [
        'id' => 'livre',
        'titulo' => ($negativo ? 'Faltam ' : 'Livre ') . $prazo,
        'conteudo' => $quadro,
        'complemento' => null,
        'descricao' => null,
    ]) ?>

    <?php if ($gastos['vazio']) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nada lançado em ' . $mesDeHoje,
            'texto' => 'Receitas, despesas e compras aparecem aqui.',
            'acao' => $botao(['texto' => 'Lançar a primeira', 'icone' => 'plus', 'url' => '/pessoal/lancar']),
        ]) ?>
    <?php else : ?>
        <?php
        // Os gastos do mês (D2).
        $corpo = '<div class="inicio__total"><div class="inicio__conta"><p class="inicio__valor">' . h($moeda($gastos['total'])) . '</p>';
        if ($gastos['orcamento'] !== null) {
            $faixa = $gastos['orcamento']['faixa'];
            $corpo .= '<p class="inicio__rotulo">' . h(sprintf('%d%% do orçamento de %s', $gastos['orcamento']['porcentagem'], $moeda($gastos['orcamento']['limite']))) . '</p></div>'
                . '<span class="faixa faixa--' . h($faixa->value) . '">' . h($faixa->rotulo()) . '</span></div>'
                . $this->element('Financeiro.medidor', ['valor' => $gastos['orcamento']['gasto'], 'total' => $gastos['orcamento']['limite'], 'cor' => $faixa->value, 'tamanho' => 'grande']);
        } else {
            $corpo .= '</div></div>';
        }
        $cartoesDoMes = array_sum(array_column($gastos['cartoes'], 'valor'));
        $nomesDosCartoes = array_column($gastos['cartoes'], 'nome');
        $corpo .= '<ul class="inicio__composicao">';
        foreach ([
            ['check-circle', 'pago', 'Já pago da conta', $gastos['conta'], 'Saiu do saldo'],
            ['credit-card', 'cartao', 'No cartão de crédito', $cartoesDoMes, $nomesDosCartoes === [] ? 'Nenhuma compra' : 'Compras no ' . $juntar($nomesDosCartoes)],
            ['receipt', 'pendente', 'Ainda pendente', $gastos['pendente'], 'Contas do mês, fora do total'],
        ] as [$desenho, $tipo, $rotulo, $valorDoItem, $nota]) {
            $corpo .= '<li class="inicio__componente"><span class="inicio__icone inicio__icone--' . $tipo . '" aria-hidden="true">' . $this->element('icone', ['nome' => $desenho, 'preenchido' => true]) . '</span>'
                . '<span><span class="inicio__rotulo inicio__rotulo--forte">' . h($rotulo) . '</span>'
                . '<span class="inicio__valor">' . h($moeda($valorDoItem)) . '</span>'
                . '<span class="inicio__rotulo">' . h($nota) . '</span></span></li>';
        }
        $corpo .= '</ul><p class="inicio__rotulo">Compra no crédito conta uma vez, no mês da compra. Pagar a fatura não soma de novo.'
            . ($livre['pessoas'] === [] ? '' : ($umaPessoa ? ' O que sua mãe retira' : ' O que as pessoas retiram') . ' das contas fica fora deste total.') . '</p>';
        echo $this->element('secao', [
            'id' => 'gastos',
            'titulo' => 'Seus gastos em ' . $mesDeHoje,
            'conteudo' => $corpo,
            'complemento' => $link('Ver orçamento', '/pessoal/orcamento'),
            'descricao' => null,
        ]);
        ?>

        <?php if ($inicio['cartoes'] !== [] || $inicio['bancos'] !== []) : ?>
            <div class="inicio__paineis">
                <?php foreach ($inicio['cartoes'] as $item) : ?>
                    <?php
                    $cartao = $item['cartao'];
                    $corpo = '<a class="inicio__cabeca" href="' . h($this->Url->build('/pessoal/cartoes/' . $cartao->id)) . '">'
                        . $this->element('Financeiro.arte_cartao', ['banco' => $cartao->conta?->banco, 'marca' => $cartao->conta?->banco ?? $item['nome'], 'tamanho' => 'pequena'])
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
                        $corpo .= '<li><a href="' . h($this->Url->build('/pessoal/cartoes/' . $cartao->id . '/faturas/' . $fatura['mes']->format('Y-m'))) . '">'
                            . '<span class="inicio__conta"><span class="inicio__rotulo">' . h(sprintf('Fatura de %s, vence em %d de %s', $nomeDoMes($fatura['mes']), $fatura['vence_em']->day, $nomeDoMes($fatura['vence_em']))) . '</span>'
                            . '<strong>' . h($moeda($fatura['situacao'] === 'aberta' ? $fatura['total'] : $fatura['falta'])) . '</strong></span>'
                            . $this->element('situacao_fatura', ['situacao' => $fatura['situacao']]) . '</a></li>';
                    }
                    $corpo .= '</ul>';
                    ?>
                    <section class="secao inicio__painel" aria-label="<?= h('Cartão ' . $item['nome']) ?>"><?= $corpo ?></section>
                <?php endforeach; ?>

                <?php foreach ($inicio['bancos'] as $banco) : ?>
                    <?php
                    $conta = $banco['conta'];
                    $nome = preg_replace('/^Conta\s+/u', '', (string)$conta->nome);
                    $corpo = '<a class="inicio__cabeca" href="' . h($this->Url->build('/pessoal/contas-bancarias/' . $conta->id . '/extrato')) . '">'
                        . $this->element('Financeiro.arte_cartao', ['banco' => $conta->banco, 'marca' => $conta->banco ?? $nome, 'tamanho' => 'pequena'])
                        . '<span class="inicio__conta"><span class="inicio__nome">' . h($nome) . '</span><span class="inicio__rotulo">Entradas e retiradas</span></span>'
                        . '<span class="inicio__direita"><span class="inicio__valor">' . h($comSinal($banco['saldo'])) . '</span>'
                        . '<span class="inicio__rotulo">de saldo</span></span></a>'
                        . '<dl class="inicio__movimento">'
                        . '<div><dt class="inicio__rotulo">Entrou em ' . h($mesDeHoje) . '</dt><dd class="inicio__entrou">' . h('+ ' . $moeda($banco['entrou'])) . '</dd></div>'
                        . '<div><dt class="inicio__rotulo">Saiu em ' . h($mesDeHoje) . '</dt><dd>' . h($menos($banco['saiu'])) . '</dd></div></dl>';
                    if ($banco['partes'] !== []) {
                        $corpo .= $this->element('Financeiro.barra_dividida', ['partes' => array_map(
                            fn(array $parte): array => ['valor' => $parte['saldo'], 'cor' => $parte['nome'] === null ? Banco::cor($conta->banco) : 'mae'],
                            $banco['partes'],
                        ), 'tamanho' => 'fina']);
                        $corpo .= '<ul class="inicio__lista inicio__lista--partes">';
                        foreach ($banco['partes'] as $parte) {
                            $dono = $parte['nome'] === null ? 'Seu' : ($umaPessoa ? 'Da sua mãe' : 'De ' . $parte['nome']);
                            $corpo .= '<li><span class="inicio__cor inicio__cor--' . h($parte['nome'] === null ? Banco::cor($conta->banco) : 'mae') . '" aria-hidden="true"></span>'
                                . '<span class="inicio__conta"><span class="inicio__nome inicio__nome--parte">' . h($dono) . '</span>'
                                . '<span class="inicio__rotulo">' . h(sprintf('Entrou %s, saiu %s', $moeda($parte['entrou']), $moeda($parte['saiu']))) . '</span></span>'
                                . '<strong>' . h($comSinal($parte['saldo'])) . '</strong></li>';
                        }
                        $corpo .= '</ul>';
                    }
                    foreach ($rendimentosSoltos as $posicao => $item) {
                        if ($item['banco'] !== null && $item['banco'] === $conta->banco) {
                            $corpo .= $rendimento($item);
                            unset($rendimentosSoltos[$posicao]);
                        }
                    }
                    ?>
                    <section class="secao inicio__painel" aria-label="<?= h($nome) ?>"><?= $corpo ?></section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($rendimentosSoltos !== []) : ?>
        <?= $this->element('secao', [
            'id' => 'rendimento',
            'titulo' => 'Rendimento em ' . $mesDeHoje,
            'conteudo' => implode('', array_map($rendimento, $rendimentosSoltos)),
            'complemento' => $link('Ver investimentos', '/pessoal/investimentos'),
            'descricao' => null,
        ]) ?>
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
            $lista .= '<li><a class="inicio__vencimento' . ($dias < 0 ? ' inicio__vencimento--atrasado' : '') . '" href="' . h($this->Url->build($fatura
                ? '/pessoal/cartoes/' . $item['cartao_id'] . '/faturas/' . $item['competencia']->format('Y-m') . '/pagar'
                : ContasAPagarDoMes::caminhoDoPagar('/pessoal/contas-a-pagar', $item, $hoje))) . '">'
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
            'descricao' => null,
        ]);

        // Onde mais gastei.
        $lista = '';
        $maior = max([1, ...array_column($inicio['categorias'], 'gasto')]);
        foreach ($inicio['categorias'] as $item) {
            $porcentagem = $item['porcentagem'] === null ? '' : $item['porcentagem'] . '%' . match ($item['faixa']?->value) {
                'atencao' => ', atenção',
                'critico' => ', crítico',
                default => '',
            };
            $lista .= '<li class="inicio__categoria"><span class="inicio__linha">' . $icone($item['icone'], $item['cor']) . '<span class="inicio__conta">' . h($item['categoria']->nome) . '</span>'
                . '<span class="inicio__rotulo">' . h($porcentagem) . '</span><strong>' . h($moeda($item['gasto'])) . '</strong></span>'
                . $this->element('Financeiro.medidor', [
                    'valor' => $item['gasto'],
                    'total' => $item['limite'] ?? $maior,
                    'cor' => $item['faixa']?->value ?? 'tranquilo',
                    'tamanho' => 'normal',
                ]) . '</li>';
        }
        echo $this->element('secao', [
            'id' => 'categorias',
            'titulo' => 'Onde mais gastei',
            'conteudo' => $lista === '' ? '<p class="inicio__rotulo">Nenhum gasto em ' . h($mesDeHoje) . '.</p>' : '<ul class="inicio__categorias">' . $lista . '</ul>',
            'complemento' => $link('Ver orçamento', '/pessoal/orcamento'),
            'descricao' => null,
        ]);
        ?>
    </div>

    <div class="inicio__duas">
        <?php
        // Patrimônio, com o gráfico de janeiro até hoje.
        $patrimonio = $inicio['patrimonio'];
        $corpo = '<p class="inicio__valor">' . h($comSinal($patrimonio['total'])) . '</p>'
            . $this->element('Financeiro.grafico_linha', [
                'pontos' => array_map(fn(array $mes): array => ['rotulo' => mb_substr($nomeDoMes($mes['mes']), 0, 3), 'valor' => $mes['valor']], $patrimonio['evolucao']),
                'descricao' => 'Patrimônio no fim de cada mês',
                'ocultos' => $ocultos,
            ])
            . '<dl class="inicio__movimento inicio__movimento--solto">';
        foreach ($patrimonio['partes'] as $parte) {
            $corpo .= '<div><dt class="inicio__rotulo">' . h($parte['nome']) . '</dt><dd>' . h($comSinal($parte['valor'])) . '</dd></div>';
        }
        $corpo .= '</dl>';
        echo $this->element('secao', ['id' => 'patrimonio', 'titulo' => 'Patrimônio', 'conteudo' => $corpo, 'complemento' => null, 'descricao' => null]);

        // Comprometido adiante: as contas fixas e as parcelas de cada cartão nos próximos meses.
        $cartoesAdiante = [];
        foreach ($livre['adiante'] as $mes) {
            foreach ($mes['cartoes'] as $cartao) {
                $cartoesAdiante[$cartao['nome']] = true;
            }
        }
        $maior = max([1, ...array_column($livre['adiante'], 'total')]);
        $corpo = '<ul class="inicio__chaves"><li><span class="inicio__chave inicio__chave--pendentes" aria-hidden="true"></span>Contas fixas</li>';
        foreach (array_keys($cartoesAdiante) as $nome) {
            $corpo .= '<li><span class="inicio__chave inicio__chave--inter" aria-hidden="true"></span>' . h('Parcelas ' . $nome) . '</li>';
        }
        $corpo .= '</ul><ol class="inicio__adiante">';
        foreach ($livre['adiante'] as $mes) {
            $parcelas = array_sum(array_column($mes['cartoes'], 'valor'));
            $leitura = sprintf('%s: %s, contas fixas %s e parcelas %s', $nomeDoMes($mes['mes']), $moeda($mes['total']), $moeda($mes['contas']), $moeda($parcelas));
            $altura = fn(int $valorDaParte): int => (int)round(100 * $valorDaParte / $maior);
            $corpo .= '<li class="inicio__mes" aria-label="' . h($leitura) . '">'
                . '<span class="inicio__soma" aria-hidden="true">' . h($ocultos ? Mascara::PONTOS : number_format(intdiv($mes['total'], 100), 0, ',', '.')) . '</span>'
                . '<svg class="inicio__coluna" viewBox="0 0 26 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">'
                . '<rect class="inicio__coluna-contas" x="0" y="' . (100 - $altura($mes['contas'])) . '" width="26" height="' . $altura($mes['contas']) . '"/>'
                . '<rect class="inicio__coluna-parcelas" x="0" y="' . (100 - $altura($mes['total'])) . '" width="26" height="' . $altura($parcelas) . '"/>'
                . '</svg><span class="inicio__rotulo" aria-hidden="true">' . h(mb_substr($nomeDoMes($mes['mes']), 0, 3)) . '</span></li>';
        }
        $corpo .= '</ol>';
        foreach ($livre['descontadas'] as $fatura) {
            $corpo .= '<p class="inicio__rotulo">' . h(sprintf('A fatura de %s do %s já foi descontada do livre.', $nomeDoMes($fatura['mes']), $fatura['nome'])) . '</p>';
        }
        echo $this->element('secao', ['id' => 'adiante', 'titulo' => 'Comprometido adiante', 'conteudo' => $corpo, 'complemento' => null, 'descricao' => null]);
        ?>
    </div>

    <?php if ($inicio['checklist'] !== null && ($inicio['checklist']['contas'] !== [] || $inicio['checklist']['assinaturas'] !== [])) : ?>
        <?= $this->element('checklist', ['checklist' => $inicio['checklist']]) ?>
    <?php else : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhuma conta fixa ainda',
            'texto' => 'Cadastre as contas que você paga todo mês e as assinaturas para conferir aqui o que já foi pago.',
            'acao' => $botao(['texto' => 'Cadastrar contas fixas', 'icone' => 'plus', 'url' => '/pessoal/contas-fixas/nova']),
        ]) ?>
    <?php endif; ?>
</div>
