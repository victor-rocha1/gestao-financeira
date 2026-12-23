<?php
/**
 * Uma compra no cartão na gaveta da fatura (HU-20; Figma: Co-fatura-inter-item,
 * Ce-fatura-inter-item e Co-excluir-parcelamento): a parcela desta fatura, os dados da compra,
 * Mover para outra fatura aberta (HU-36), Editar e Excluir. Excluir pede confirmação dizendo quantas parcelas ficam (as de faturas
 * fechadas) e quantas saem. Com tudo em faturas fechadas, não há Excluir: só a categoria e a
 * descrição mudam.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $detalhe CartoesController::compraDaFatura()
 * @var string $fatura Endereço da fatura (o Fechar).
 */
use App\Apoio\Formatador;
use Financeiro\Action\EditarCompraNoCartao;

$lancamento = $detalhe['lancamento'];
$parcelas = $detalhe['parcelas'];
$parcela = $detalhe['parcela'];
$travadas = $detalhe['travadas'];
$total = count($parcelas);
$parcelado = $total > 1;
$endereco = $detalhe['endereco'];
$categoria = $detalhe['categoria'];
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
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
// "na fatura de maio de 2027", "de fevereiro a maio de 2027" ou "de novembro de 2026 a abril de 2027".
$periodo = function (array $grupo): string {
    $primeiro = $grupo[0]['mes'];
    $ultimo = $grupo[count($grupo) - 1]['mes'];
    $mes = fn($data): string => Formatador::nomeDoMes($data);
    if ($primeiro->equals($ultimo)) {
        return 'na fatura de ' . $mes($primeiro) . ' de ' . $primeiro->year;
    }
    if ($primeiro->year === $ultimo->year) {
        return 'de ' . $mes($primeiro) . ' a ' . $mes($ultimo) . ' de ' . $ultimo->year;
    }

    return 'de ' . $mes($primeiro) . ' de ' . $primeiro->year . ' a ' . $mes($ultimo) . ' de ' . $ultimo->year;
};

$naFatura = 'na fatura de ' . Formatador::nomeDoMes($parcela['mes']);
$dados = [];
if ($parcelado) {
    $dados['Valor total'] = $moeda($lancamento->valor_total_centavos);
}
$dados['Comprado em'] = Formatador::formatarData($lancamento->data) . ' de ' . $lancamento->data->year;
$dados['Categoria'] = $categoria->pai === null ? $categoria->nome : $categoria->pai->nome . ', ' . $categoria->nome;
if ($parcelado) {
    $daqui = array_filter($parcelas, fn(array $outra): bool => $outra['numero'] >= $parcela['numero']);
    $dados['Falta pagar, com esta'] = $moeda(array_sum(array_column($daqui, 'valor')));
    $ultima = $parcelas[$total - 1]['mes'];
    $dados['Última parcela'] = Formatador::formatarMes($ultima->year, $ultima->month);
}

ob_start();
?>
<div class="detalhe">
    <div>
        <p class="detalhe__valor"><?= h($moeda($parcela['valor'])) ?></p>
        <p class="compra__parcela"><?= h($parcelado ? "Parcela {$parcela['numero']} de $total $naFatura" : 'À vista ' . $naFatura) ?></p>
    </div>
    <dl class="detalhe__dados">
        <?php foreach ($dados as $rotulo => $texto) : ?>
            <div>
                <dt><?= h($rotulo) ?></dt>
                <dd><?= h($texto) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>

    <?php if ($parcelado) : ?>
        <?= $botao(['texto' => 'Ver compras parceladas', 'variacao' => 'discreto', 'url' => '/pessoal/cartoes/parceladas']) ?>
    <?php endif; ?>

    <?php if ($travadas === $total) : ?>
        <p class="formulario__ajuda"><?= h(($detalhe['destinos'] ?? []) === [] ? EditarCompraNoCartao::TUDO_TRAVADO : 'A fatura fechou: o valor e as parcelas não mudam mais. Se o banco lançou depois, mova a compra.') ?></p>
    <?php endif; ?>

    <?php if (($detalhe['destinos'] ?? []) !== []) : ?>
        <?php
        // Mover para outra fatura aberta (HU-36), para quando o banco atrasa o lançamento.
        $opcoes = [];
        foreach ($detalhe['destinos'] as $destino) {
            $opcoes[$destino->format('Y-m')] = Formatador::formatarMes($destino->year, $destino->month);
        }
        ?>
        <?= $this->Form->create(null, ['url' => $endereco . '/mover', 'class' => 'compra__mover']) ?>
            <?= $this->Form->hidden('versao', ['value' => (string)$lancamento->versao]) ?>
            <?= $this->Form->control('para', [
                'type' => 'select',
                'label' => $parcelado ? 'Mover as parcelas que faltam para a fatura de' : 'Mover para a fatura de',
                'options' => $opcoes,
                'required' => false,
            ]) ?>
            <?= $botao(['texto' => 'Mover', 'variacao' => 'secundario', 'icone' => 'arrow-right', 'tipo' => 'submit']) ?>
        <?= $this->Form->end() ?>
    <?php endif; ?>

    <div class="detalhe__acoes detalhe__acoes--iguais">
        <?php if ($travadas < $total) : ?>
            <?= $botao([
                'texto' => 'Excluir',
                'variacao' => 'secundario',
                'icone' => 'trash',
                'atributos' => [
                    'aria-haspopup' => 'dialog',
                    'x-data' => 'modal',
                    'data-modal' => 'confirmar-excluir',
                    'x-on:click' => 'abrir',
                ],
            ]) ?>
        <?php endif; ?>
        <?= $botao(['texto' => 'Editar compra', 'icone' => 'pencil-simple', 'url' => $endereco . '/editar']) ?>
    </div>
</div>
<?php
$conteudo = (string)ob_get_clean();

echo $this->element('gaveta', [
    'id' => 'detalhe-compra',
    'titulo' => $lancamento->descricao ?? $categoria->nome,
    'fechar' => $fatura,
    'conteudo' => $conteudo,
]);

if ($travadas === $total) {
    return;
}

$ficam = array_slice($parcelas, 0, $travadas);
$saem = array_slice($parcelas, $travadas);
$avisos = '';
if ($ficam !== []) {
    $avisos .= $this->element('aviso_fixo', [
        'tipo' => 'sucesso',
        'titulo' => $travadas === 1 ? '1 parcela em fatura fechada continua' : "$travadas parcelas em faturas fechadas continuam",
        'texto' => ucfirst($periodo($ficam)) . '.',
    ]);
}
$valores = array_unique(array_column($saem, 'valor'));
$quantas = count($saem);
if ($quantas === 1) {
    $quanto = $moeda($saem[0]['valor']) . ', ' . $periodo($saem);
} else {
    $quanto = (count($valores) === 1 ? $moeda($saem[0]['valor']) . ' por mês' : $moeda(array_sum(array_column($saem, 'valor'))) . ' no total')
        . ', ' . $periodo($saem);
}
$avisos .= $this->element('aviso_fixo', [
    'tipo' => 'erro',
    'titulo' => $quantas === 1 ? ($parcelado ? '1 parcela sai da fatura' : 'A compra sai da fatura') : "$quantas parcelas saem das faturas",
    'texto' => $quanto . '.',
]);

// O foco abre no Manter: excluir não deve ser o caminho de um Enter distraído.
$confirmar = '<div class="compra__avisos">' . $avisos . '</div>'
    . $this->Form->create(null, ['url' => $endereco . '/excluir', 'class' => 'modal__acoes'])
    . $this->Form->hidden('versao', ['value' => (string)$lancamento->versao])
    . $botao([
        'texto' => 'Manter compra',
        'variacao' => 'secundario',
        'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus'],
    ])
    . $botao([
        'texto' => $travadas === 0 ? 'Excluir compra' : ($quantas === 1 ? 'Excluir 1 parcela' : "Excluir $quantas parcelas"),
        'variacao' => 'perigo',
        'tipo' => 'submit',
    ])
    . $this->Form->end();

echo $this->element('modal', [
    'id' => 'confirmar-excluir',
    'titulo' => 'Excluir esta compra?',
    'conteudo' => $confirmar,
    'vidro' => false,
]);
