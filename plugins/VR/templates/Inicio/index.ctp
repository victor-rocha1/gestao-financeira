<?php
/**
 * Início da empresa (HU-33 F4; Figma: Co-vr-ini-cio, Co-vr-ini-cio-sem-lanc-amentos e as
 * versões do celular). O título e o menu vêm do layout `perfil`.
 *
 * @var \App\View\AppView $this
 * @var \Cake\I18n\Date $hoje
 * @var array{saldo: int, pagamentos: int, impostos: int, faturas: int, livre: int} $livre
 * @var array{mes: \Cake\I18n\Date, vazio: bool, entrou: int, gastos: int, retirou: int, ficou: int, categorias: list<array{nome: string, valor: int}>} $mes
 * @var list<array<string, mixed>> $proximos
 * @var string|null $problemaDaCopia O que há de errado com a cópia diária (HT-08).
 * @var list<array<string, mixed>> $avisos O que vence nos próximos dias (HU-37).
 * @var bool $valoresOcultos Os valores viram "R$ ••••" (HU-37).
 */
use App\Apoio\Formatador;
use App\Apoio\Mascara;
use Cake\Core\Configure;

$empresa = (string)Configure::read('identidade.empresa.nome');
$moeda = fn(int $centavos): string => Mascara::moeda($centavos, !empty($valoresOcultos));
$nomeDoMes = mb_convert_case(Formatador::nomeDoMes($mes['mes']), MB_CASE_TITLE);
$botao = fn(array $dados): string => $this->element('botao', $dados + [
    'variacao' => 'principal',
    'icone' => null,
    'imagem' => null,
    'tipo' => 'button',
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);
$link = fn(string $texto, string $url): string => '<a class="botao botao--discreto" href="' . h($url) . '">' . h($texto) . '</a>';

$legenda = [];
if ($livre['pagamentos'] > 0) {
    $legenda[] = ['Pagamentos', $livre['pagamentos'], 'ainda não pagos', 'mae'];
}
if ($livre['impostos'] > 0) {
    $legenda[] = ['Separado para impostos', $livre['impostos'], 'próximos meses', 'reservas'];
}
if ($livre['faturas'] > 0) {
    $legenda[] = ['Fatura do cartão', $livre['faturas'], 'a pagar', 'bradesco'];
}
$quadroLivre = $this->element('Financeiro.valor_livre', ['livre' => $livre['livre']])
    . '<p class="inicio__ajuda">' . h(sprintf('É o que sobra dos %s da conta depois de separar o que já tem destino%s', $moeda($livre['saldo']), $legenda === [] ? '.' : ':')) . '</p>';
if ($legenda !== []) {
    $quadroLivre .= $this->element('Financeiro.barra_dividida', ['partes' => array_merge(
        [['valor' => max(0, $livre['livre']), 'cor' => 'principal']],
        array_map(fn(array $item): array => ['valor' => $item[1], 'cor' => $item[3]], $legenda),
    ), 'tamanho' => 'grande']);
    $quadroLivre .= '<ul class="inicio__legenda">';
    foreach ($legenda as [$rotulo, $valor, $nota, $cor]) {
        $quadroLivre .= '<li class="inicio__parte"><span class="inicio__chave inicio__chave--' . $cor . '" aria-hidden="true"></span>'
            . '<span class="inicio__item"><span class="inicio__rotulo">' . h($rotulo) . '</span> <strong>' . h('− ' . $moeda($valor)) . '</strong> <span class="inicio__rotulo">' . h($nota) . '</span></span></li>';
    }
    $quadroLivre .= '</ul>';
}
$this->start('acoes');
echo $this->element('olho', ['ocultos' => !empty($valoresOcultos), 'url' => '/vr/configuracoes/valores']);
$this->end();
?>
<div class="inicio inicio-vr">
    <?= $this->element('Financeiro.aviso_da_copia', ['problemaDaCopia' => $problemaDaCopia, 'configuracoes' => '/vr/configuracoes']) ?>
    <?= $this->element('Financeiro.avisos_de_vencimento', ['avisos' => $avisos, 'hoje' => $hoje, 'lista' => '/vr/pagamentos']) ?>
    <?= $this->element('secao', [
        'id' => 'livre',
        'titulo' => 'Livre no caixa da ' . $empresa,
        'conteudo' => $quadroLivre,
        'complemento' => null,
        'descricao' => null,
    ]) ?>

    <?php if ($mes['vazio']) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nada lançado em ' . mb_strtolower($nomeDoMes),
            'texto' => 'Gastos, entradas e retiradas aparecem aqui.',
            'acao' => $botao(['texto' => 'Lançar o primeiro', 'icone' => 'plus', 'url' => '/vr/lancar']),
        ]) ?>
    <?php else : ?>
        <?php
        $resumo = '<dl class="inicio-vr__mes">';
        foreach ([
            ['Entrou', $mes['entrou'], 'entrou'],
            ['Gastos da empresa', $mes['gastos'], 'gastos'],
            ['Você retirou', $mes['retirou'], 'retirou'],
            ['Ficou na ' . $empresa, $mes['ficou'], 'ficou'],
        ] as [$rotulo, $valor, $classe]) {
            $resumo .= '<div><dt class="inicio-vr__rotulo">' . h($rotulo) . '</dt><dd class="inicio-vr__valor inicio-vr__valor--' . $classe . '">' . h($moeda($valor)) . '</dd></div>';
        }
        $resumo .= '</dl>';
        echo $this->element('secao', [
            'id' => 'mes',
            'titulo' => $nomeDoMes . ' na ' . $empresa,
            'conteudo' => $resumo,
            'complemento' => $link('Ver relatórios', '/vr/relatorios'),
            'descricao' => null,
        ]);
        ?>
    <?php endif; ?>

    <?php if ($proximos !== []) : ?>
        <?php
        $lista = '';
        foreach ($proximos as $item) {
            $dias = (int)$hoje->diffInDays($item['vence_em'], false);
            $lista .= $this->element('linha', [
                'titulo' => $item['nome'],
                'descricao' => $dias < 0 ? 'Atrasado' : ($dias === 0 ? 'Hoje' : sprintf('Em %d %s', $dias, $dias === 1 ? 'dia' : 'dias')),
                'icone' => 'calendar-blank',
                'cor' => 'principal',
                'valor' => $moeda($item['valor']),
                'complemento' => null,
                'url' => $item['recorrencia_id'] !== null ? '/vr/pagamentos/' . $item['recorrencia_id'] . '/pagar' : '/vr/pagamentos',
                'tipo' => null,
                'atributos' => [],
            ]);
        }
        echo $this->element('secao', [
            'id' => 'proximos',
            'titulo' => 'Próximos pagamentos',
            'conteudo' => $lista,
            'complemento' => $link('Ver pagamentos', '/vr/pagamentos'),
            'descricao' => null,
        ]);
        ?>
    <?php endif; ?>

    <?php if ($mes['categorias'] !== []) : ?>
        <?php
        $gastou = '<ul class="inicio-vr__categorias">';
        foreach ($mes['categorias'] as $item) {
            $gastou .= '<li><span>' . h($item['nome']) . '</span> <strong>' . h($moeda($item['valor'])) . '</strong></li>';
        }
        $gastou .= '</ul>';
        echo $this->element('secao', [
            'id' => 'gastou',
            'titulo' => 'Com o que a ' . $empresa . ' gastou',
            'conteudo' => $gastou,
            'complemento' => null,
            'descricao' => null,
        ]);
        ?>
    <?php endif; ?>
</div>
