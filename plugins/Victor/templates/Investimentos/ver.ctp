<?php
/**
 * Uma aplicação (HU-22; Figma: Co-investimento-detalhes e Ce-investimento-detalhes): o saldo, o
 * aplicado e o que rendeu; o saldo por mês no ano; os registros do mais novo para o mais
 * antigo; e, ao lado, sobre a aplicação. O botão Atualizar saldo chega na HU-23; até lá, o
 * Editar fica no lugar dele.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $detalhe ListaDeInvestimentos::detalhe()
 */
use App\Apoio\Formatador;
use Financeiro\Enum\ResgateInvestimento;
use Financeiro\Enum\TipoInvestimento;
use Financeiro\Enum\TipoLancamento;

/** @var \Financeiro\Model\Entity\Investimento $investimento */
$investimento = $detalhe['investimento'];
$endereco = "/pessoal/investimentos/{$investimento->id}";
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$sinal = fn(int $centavos): string => ($centavos < 0 ? '− ' : '+ ') . Formatador::formatarMoeda(abs($centavos));
$botao = fn(array $dados): string => $this->element('botao', $dados + [
    'variacao' => 'principal',
    'icone' => null,
    'imagem' => null,
    'tipo' => 'button',
    'url' => null,
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);
$bloco = fn(string $id, string $titulo, string $conteudo): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => null,
    'descricao' => null,
]);

$this->start('acoes');
echo $botao(['texto' => 'Editar', 'variacao' => 'secundario', 'icone' => 'pencil-simple', 'url' => "$endereco/editar"]);
$this->end();

$rendeu = $sinal($detalhe['rendeu']);
if ($detalhe['aplicado'] > 0) {
    $rendeu .= ' (' . number_format(100 * $detalhe['rendeu'] / $detalhe['aplicado'], 1, ',', '.') . '%)';
}

$registros = '';
foreach ($detalhe['registros'] as $registro) {
    $dia = Formatador::formatarData($registro['data']);
    [$titulo, $descricao, $valor, $complemento] = match ($registro['tipo']) {
        TipoLancamento::Aporte->value => ['Aporte', $dia . ($registro['outraConta'] ? ', da ' . $registro['outraConta'] : ''), $moeda(abs($registro['valor'])), null],
        TipoLancamento::Resgate->value => ['Resgate', $dia . ($registro['outraConta'] ? ', para a ' . $registro['outraConta'] : ''), $moeda(abs($registro['valor'])), null],
        TipoLancamento::Rendimento->value => ['Saldo atualizado', $dia, $moeda($registro['saldo']), $sinal($registro['valor'])],
        TipoLancamento::Abertura->value => ['Saldo de abertura', $dia, $moeda($registro['saldo']), null],
        default => [$registro['valor'] < 0 ? 'Saída' : 'Entrada', $dia . ($registro['outraConta'] ? ', ' . $registro['outraConta'] : ''), $sinal($registro['valor']), null],
    };
    $registros .= $this->element('linha', [
        'titulo' => $titulo,
        'descricao' => $descricao,
        'icone' => null,
        'cor' => 'principal',
        'url' => null,
        'tipo' => null,
        'valor' => $valor,
        'complemento' => $complemento,
        'atributos' => [],
    ]);
}
if ($registros === '') {
    $registros = '<p class="investimentos__nada">Nenhum registro ainda.</p>';
}

$tipo = TipoInvestimento::tryFrom($investimento->tipo) ?? TipoInvestimento::Outro;
$dados = [
    'Objetivo' => $investimento->objetivo?->nome ?? 'Sem objetivo',
    'Tipo' => $tipo->rotulo(),
    'Resgate' => ResgateInvestimento::tryFrom($investimento->resgate)?->rotulo() ?? ResgateInvestimento::Outro->rotulo(),
];
if ($investimento->vence_em !== null) {
    $dados['Vence em'] = Formatador::formatarData($investimento->vence_em) . ' de ' . $investimento->vence_em->year;
}
$dados['Rendimento'] = 'Bruto, informado por você';
$sobre = '<dl class="detalhe__dados">';
foreach ($dados as $rotulo => $texto) {
    $sobre .= '<div><dt>' . h($rotulo) . '</dt> <dd>' . h($texto) . '</dd></div>';
}
$sobre .= '</dl>';
?>
<div class="investimentos">
    <section class="investimentos__painel" aria-label="Resumo do investimento">
        <?= $this->element('resumo', ['itens' => [
            ['rotulo' => 'Saldo', 'valor' => $moeda($detalhe['saldo'])],
            ['rotulo' => 'Aplicado', 'valor' => $moeda($detalhe['aplicado'])],
            ['rotulo' => 'Rendeu', 'valor' => $rendeu, 'cor' => 'sucesso'],
        ]]) ?>
    </section>
    <div class="investimentos__colunas">
        <div class="investimentos__coluna">
            <?= $bloco('saldo-por-mes', 'Saldo por mês', $this->element('Financeiro.grafico_linha', [
                'pontos' => array_map(fn(array $mes): array => [
                    'rotulo' => mb_substr(Formatador::nomeDoMes($mes['mes']), 0, 3),
                    'valor' => $mes['valor'],
                ], $detalhe['evolucao']),
                'descricao' => 'Saldo no fim de cada mês',
            ])) ?>
            <?= $bloco('registros', 'Registros', $registros) ?>
        </div>
        <div class="investimentos__coluna">
            <?= $bloco('sobre', 'Sobre a aplicação', $sobre) ?>
        </div>
    </div>
</div>
