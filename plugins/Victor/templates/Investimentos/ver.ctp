<?php
/**
 * Uma aplicação (HU-22; Figma: Co-investimento-detalhes e Ce-investimento-detalhes): o saldo, o
 * aplicado e o que rendeu; o saldo por mês no ano; os registros do mais novo para o mais
 * antigo; e, ao lado, sobre a aplicação, com o Editar.
 *
 * Com parte de outra pessoa (HU-25), o topo é só a sua parte; o gráfico e os registros são da
 * aplicação inteira, como no aplicativo do banco.
 *
 * Atualizar saldo (HU-23; Figma: Co-investimento-atualizar-saldo e Ce-investimento-atualizar-saldo):
 * o modal mostra quanto rendeu ao digitar e pergunta se houve aporte ou resgate sem lançar. O
 * último saldo informado, nos Registros, abre a confirmação para excluí-lo.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $detalhe ListaDeInvestimentos::detalhe()
 * @var bool $umaPessoa Só uma pessoa cadastrada: é a mãe.
 * @var \Cake\I18n\Date $hoje
 * @var array<string, array{nome: string, saldo: int, desde: string, nomes: list<string>}> $categorias A desta aplicação, se der para atualizar.
 * @var int|null $ultimoSaldo O lançamento do último saldo informado.
 * @var \Financeiro\Form\SaldoDoInvestimentoForm $formDoSaldo
 * @var bool $abrirSaldo O modal abre sozinho (voltou com erro).
 * @var string $chave A chave do envio do Atualizar saldo.
 */
use App\Apoio\Formatador;
use Financeiro\Enum\Banco;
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

$parte = $detalhe['parte'];
$meu = fn(string $numero): int => $detalhe[$numero] - ($parte[$numero] ?? 0);
$daPessoa = $parte === null ? null : ($umaPessoa ? 'da sua mãe' : 'de ' . $parte['nome']);
$rendeu = $sinal($meu('rendeu'));
if ($meu('aplicado') > 0) {
    $rendeu .= ' (' . number_format(100 * $meu('rendeu') / $meu('aplicado'), 1, ',', '.') . '%)';
}

if ($investimento->conta?->arquivada_em === null) {
    $this->start('acoes');
    echo $botao(['texto' => 'Aplicar ou resgatar', 'variacao' => 'secundario', 'url' => "/pessoal/investimentos/movimentar/aplicar?investimento={$investimento->id}"]);
    $this->end();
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
    // O último saldo informado abre a confirmação para excluí-lo (arquivada, nada muda).
    $excluivel = $registro['lancamento_id'] === $ultimoSaldo && $investimento->conta?->arquivada_em === null;
    if ($excluivel) {
        // Sai só a diferença dele: o que veio depois (um aporte, por exemplo) continua.
        $saldoAntes = $detalhe['saldo'] - $registro['valor'];
        $diaDoUltimo = $dia;
        // O saldo da categoria foi repartido: a exclusão tira a parte de todas.
        $deixaDeContar = $registro['outraConta'] === null ? 'deixa de contar.' : 'deixa de contar aqui e nas outras aplicações da categoria.';
    }
    $registros .= $this->element('linha', [
        'titulo' => $titulo,
        'descricao' => $descricao,
        'icone' => null,
        'cor' => 'principal',
        // A aplicação e o resgate (HU-24) abrem em Movimentações, onde se excluem.
        'url' => in_array($registro['tipo'], [TipoLancamento::Aporte->value, TipoLancamento::Resgate->value], true)
            ? "/pessoal/movimentacoes/{$registro['lancamento_id']}"
            : null,
        'tipo' => $excluivel ? 'button' : null,
        'valor' => $valor,
        'complemento' => $complemento,
        'atributos' => $excluivel ? [
            'aria-haspopup' => 'dialog',
            'aria-label' => "Saldo atualizado em $dia, {$valor}. Excluir este saldo",
            'x-data' => 'modal',
            'data-modal' => 'excluir-saldo',
            'x-on:click' => 'abrir',
        ] : [],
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
if ($parte !== null) {
    $dados[$umaPessoa ? 'Da sua mãe' : 'De ' . $parte['nome']] = $parte['porcentagem'] . '% da aplicação, rendeu ' . $sinal($parte['rendeu']);
}
$dados['Rendimento'] = 'Bruto, informado por você';
$sobre = '<dl class="detalhe__dados">';
foreach ($dados as $rotulo => $texto) {
    $sobre .= '<div><dt>' . h($rotulo) . '</dt> <dd>' . h($texto) . '</dd></div>';
}
$sobre .= '</dl>'
    . '<div class="investimentos__editar">'
    . $botao(['texto' => 'Editar aplicação', 'variacao' => 'secundario', 'icone' => 'pencil-simple', 'url' => "$endereco/editar"])
    . '</div>';

// Excluir o último saldo informado. O foco abre no Manter.
$excluir = '';
if (isset($saldoAntes)) {
    $excluir = $this->element('aviso_fixo', [
        'tipo' => 'erro',
        'titulo' => 'O saldo volta para ' . $moeda($saldoAntes),
        'texto' => "O rendimento de $diaDoUltimo $deixaDeContar Dá para desfazer logo depois.",
    ])
        . $this->Form->create(null, ['url' => "$endereco/saldo/$ultimoSaldo/excluir", 'class' => 'modal__acoes'])
        . $botao(['texto' => 'Manter saldo', 'variacao' => 'secundario', 'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus']])
        . $botao(['texto' => 'Excluir saldo', 'variacao' => 'perigo', 'tipo' => 'submit'])
        . $this->Form->end();
}
?>
<div class="investimentos">
    <section class="investimentos__painel" aria-label="Resumo do investimento">
        <?= $this->element('resumo', ['itens' => [
            ['rotulo' => $parte === null ? 'Saldo' : 'Seu saldo', 'valor' => $moeda($meu('saldo'))],
            ['rotulo' => $parte === null ? 'Aplicado' : 'Você aplicou', 'valor' => $moeda($meu('aplicado'))],
            ['rotulo' => $parte === null ? 'Rendeu' : 'Rendeu para você', 'valor' => $rendeu, 'cor' => 'sucesso'],
        ]]) ?>
        <?php if ($parte !== null) : ?>
            <?= $this->element('Financeiro.barra_dividida', ['partes' => [
                ['valor' => $meu('saldo'), 'cor' => Banco::cor($investimento->conta?->banco)],
                ['valor' => $parte['saldo'], 'cor' => 'mae'],
            ]]) ?>
            <p class="investimentos__nota"><?= h("A aplicação toda tem {$moeda($detalhe['saldo'])}: {$moeda($parte['saldo'])} ({$parte['porcentagem']}%) são $daPessoa.") ?></p>
        <?php endif; ?>
    </section>
    <div class="investimentos__colunas">
        <div class="investimentos__coluna">
            <?= $bloco('saldo-por-mes', $parte === null ? 'Saldo por mês' : 'Saldo por mês da aplicação toda', $this->element('Financeiro.grafico_linha', [
                'pontos' => array_map(fn(array $mes): array => [
                    'rotulo' => mb_substr(Formatador::nomeDoMes($mes['mes']), 0, 3),
                    'valor' => $mes['valor'],
                ], $detalhe['evolucao']),
                'descricao' => 'Saldo no fim de cada mês',
            ])) ?>
            <?= $bloco('registros', $parte === null ? 'Registros' : 'Registros da aplicação toda', $registros) ?>
        </div>
        <div class="investimentos__coluna">
            <?= $bloco('sobre', 'Sobre a aplicação', $sobre) ?>
        </div>
    </div>
</div>
<?php if ($categorias !== []) : ?>
    <?= $this->element('Victor.atualizar_saldo', [
        'categorias' => $categorias,
        'fixa' => true,
        'form' => $formDoSaldo,
        'url' => "$endereco/saldo",
        'chave' => $chave,
        'hoje' => $hoje,
        'aberto' => $abrirSaldo,
    ]) ?>
<?php endif; ?>
<?php if ($excluir !== '') : ?>
    <?= $this->element('modal', [
        'id' => 'excluir-saldo',
        'titulo' => 'Excluir este saldo?',
        'conteudo' => $excluir,
        'vidro' => false,
    ]) ?>
<?php endif; ?>
