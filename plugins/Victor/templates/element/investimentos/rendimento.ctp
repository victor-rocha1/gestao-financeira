<?php
/**
 * Quanto rendeu no mês ou no ano todo, em Investimentos: o total, cada aplicação e, no ano, cada
 * mês (tocar abre o mês). Só a sua parte.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $periodo noAno, mes, opcoes e o ListaDeInvestimentos::noPeriodo().
 */
use App\Apoio\Formatador;
use Financeiro\Enum\TipoInvestimento;

$lista = '/pessoal/investimentos';
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$movimento = function (array $numeros) use ($moeda): string {
    $partes = array_filter([
        $numeros['aplicado'] === 0 ? '' : 'Aplicou ' . $moeda($numeros['aplicado']),
        $numeros['resgatado'] === 0 ? '' : 'Resgatou ' . $moeda($numeros['resgatado']),
    ]);

    return $partes === [] ? 'Nada aplicado nem resgatado' : implode(', ', $partes);
};
$total = $periodo['total'];
$conteudo = $this->element('Financeiro.navegacao/abas_periodo', [
    'enderecoDoMes' => $lista,
    'enderecoDoAno' => "$lista/ano",
    'mes' => $periodo['mes'],
    'noAno' => $periodo['noAno'],
    'opcoes' => $periodo['opcoes'],
]) . $this->element('resumo', ['itens' => [
    ['rotulo' => 'Rendeu', 'valor' => Formatador::formatarComSinal($total['rendeu'], true), 'cor' => $total['rendeu'] < 0 ? 'saida' : 'entrada'],
    ['rotulo' => 'Aplicou', 'valor' => $moeda($total['aplicado']), 'cor' => 'aplicacao'],
    ['rotulo' => 'Resgatou', 'valor' => $moeda($total['resgatado'])],
]]) . '<div>';
foreach ($periodo['itens'] as $item) {
    $conteudo .= $this->element('linha', [
        'titulo' => (string)$item['investimento']->conta?->nome,
        'descricao' => $movimento($item),
        'icone' => (TipoInvestimento::tryFrom($item['investimento']->tipo) ?? TipoInvestimento::Outro)->icone(),
        'cor' => 'investimento',
        'url' => "$lista/{$item['investimento']->id}",
        'valor' => Formatador::formatarComSinal($item['rendeu'], true),
    ]);
}
$conteudo .= '</div>';
if ($periodo['noAno']) {
    $conteudo .= '<div>';
    foreach ($periodo['meses'] as $item) {
        $conteudo .= $this->element('linha', [
            'titulo' => mb_convert_case(Formatador::nomeDoMes($item['mes']), MB_CASE_TITLE),
            'descricao' => $movimento($item),
            'icone' => 'calendar-blank',
            'url' => "$lista?mes=" . $item['mes']->format('Y-m'),
            'valor' => Formatador::formatarComSinal($item['rendeu'], true),
        ]);
    }
    $conteudo .= '</div>';
}
?>
<div x-data="filtros">
    <?= $this->element('secao', [
        'id' => 'rendimento',
        'titulo' => 'Quanto rendeu',
        'conteudo' => '<div class="relatorio__corpo">' . $conteudo . '</div>',
        'descricao' => 'O rendimento entra no mês em que você informa o saldo, em Atualizar saldo.',
    ]) ?>
</div>
