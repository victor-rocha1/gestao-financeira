<?php
/**
 * Detalhe de uma movimentação na gaveta (HU-12; Figma: Co-movimentac-a-o-detalhes,
 * Ce-movimentac-a-o-detalhes e Co-excluir-movimentac-a-o): o valor, os dados, o histórico de
 * alterações, Editar (o gasto simples e, desde a HU-36, os outros tipos que se editam aqui),
 * Recebi de volta (o gasto e a compra, HU-36) e Excluir, que pede confirmação mostrando o efeito
 * no saldo antes.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $detalhe ListaDeMovimentacoes::detalhe()
 * @var string|null $editavel Como se edita (TelaDeMovimentacoes::forma()); nulo: não se edita.
 * @var array<string, string>|null $outraTela Saldo de investimento ou compra no cartão: sai pela tela dele.
 * @var string $lista
 */
use App\Apoio\Formatador;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Enum\TipoLancamento;

$lancamento = $detalhe['lancamento'];
$item = $detalhe['item'];
$endereco = $lista . '/' . $lancamento->id;
$gasto = $editavel === 'gasto';
// O gasto e a compra no cartão recebem de volta o estorno ou a parte da pessoa (HU-36).
$devolve = in_array($lancamento->tipo, [TipoLancamento::Gasto->value, TipoLancamento::CompraCartao->value], true);
$editar = [
    'gasto' => 'Editar gasto',
    'transferir' => 'Editar transferência',
    'entrada' => 'Editar entrada',
    'retirada' => 'Editar retirada',
    'ajustar' => 'Editar ajuste',
    'aplicar' => 'Editar aplicação',
    'resgatar' => 'Editar resgate',
    'valor' => 'Corrigir valor',
];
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
$recebiDeVolta = fn(): string => $devolve
    ? $botao(['texto' => 'Recebi de volta', 'variacao' => 'secundario', 'icone' => 'arrow-u-up-left', 'url' => $endereco . '/devolver'])
    : '';
$linha = fn(array $dados): string => $this->element('linha', $dados + [
    'descricao' => null,
    'icone' => null,
    'cor' => 'principal',
    'valor' => null,
    'url' => null,
    'tipo' => null,
    'atributos' => [],
]);
$data = Formatador::formatarData($lancamento->data) . ' de ' . $lancamento->data->year;
$dados = array_filter([
    'Descrição' => $lancamento->descricao,
    'Data' => $data,
    'Conta' => $item['conta'],
    'Categoria' => $detalhe['categoria'],
    'De quem é' => $item['marca'] ?? ($item['parte'] === null ? 'Meu' : "Meu, com {$item['parte']}"),
], fn($valor): bool => $valor !== null && $valor !== '');
$valor = Formatador::formatarMoeda(abs($item['valor']));

ob_start();
?>
<div class="detalhe">
    <p class="detalhe__valor"><?= h($valor) ?></p>
    <dl class="detalhe__dados">
        <?php foreach ($dados as $rotulo => $texto) : ?>
            <div>
                <dt><?= h($rotulo) ?></dt>
                <dd><?= h($texto) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>

    <?php if ($detalhe['historico'] !== []) : ?>
        <section class="detalhe__historico" aria-labelledby="historico-titulo">
            <h3 class="detalhe__subtitulo" id="historico-titulo">Histórico</h3>
            <?php foreach ($detalhe['historico'] as $registro) : ?>
                <?= $linha(['titulo' => $registro['titulo'], 'descricao' => $registro['quando']]) ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($outraTela !== null) : ?>
        <p class="formulario__ajuda"><?= h($outraTela['ajuda']) ?></p>
        <div class="detalhe__acoes">
            <?= $recebiDeVolta() ?>
            <?= $botao(['texto' => $outraTela['botao'], 'variacao' => 'secundario', 'icone' => $outraTela['icone'], 'url' => $outraTela['url']]) ?>
        </div>
    <?php else : ?>
    <?php if ($editavel === null) : ?>
        <p class="formulario__ajuda"><?= MovimentarSocio::doSocio($lancamento->tipo) ? 'Este valor também está no perfil da empresa: corrija por lá, que muda os dois.' : 'Para corrigir, exclua e lance de novo.' ?></p>
    <?php endif; ?>
    <?php if ($devolve) : ?>
        <div class="detalhe__acoes"><?= $recebiDeVolta() ?></div>
    <?php endif; ?>

    <div class="detalhe__acoes">
        <?= $botao([
            'texto' => 'Excluir',
            'variacao' => 'perigo',
            'icone' => 'trash',
            'atributos' => [
                'aria-haspopup' => 'dialog',
                'x-data' => 'modal',
                'data-modal' => 'confirmar-excluir',
                'x-on:click' => 'abrir',
            ],
        ]) ?>
        <?php if ($editavel !== null) : ?>
            <?= $botao(['texto' => $editar[$editavel], 'icone' => 'pencil-simple', 'url' => $endereco . '/editar']) ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php
$conteudo = (string)ob_get_clean();

echo $this->element('gaveta', [
    'id' => 'detalhe-movimentacao',
    'titulo' => $item['titulo'],
    'fechar' => $lista,
    'conteudo' => $conteudo,
]);

// O que sai por outra tela não se exclui aqui: sem a confirmação.
if ($outraTela !== null) {
    return;
}

// O foco abre no Manter: excluir não deve ser o caminho de um Enter distraído.
$efeitos = '';
foreach ($detalhe['efeitos'] as $efeito) {
    $efeitos .= '<p class="aviso__mensagem">' . h(sprintf(
        'O saldo de %s passa de %s para %s.',
        $efeito['conta'],
        Formatador::formatarMoeda($efeito['antes']),
        Formatador::formatarMoeda($efeito['depois']),
    )) . '</p>';
}
$confirmar = '<p class="modal__texto">' . h(sprintf('%s, %s, em %s.', $item['titulo'], $valor, Formatador::formatarData($lancamento->data))) . '</p>'
    . ($efeitos === '' ? '' : '<div class="aviso aviso--atencao detalhe__efeito" role="note">'
        . $this->element('icone', ['nome' => 'warning', 'preenchido' => true])
        . '<div>' . $efeitos . '<p class="aviso__mensagem">Confira se ainda bate com o banco.</p></div></div>')
    . $this->Form->create(null, ['url' => $endereco . '/excluir', 'class' => 'modal__acoes'])
    . $this->Form->hidden('versao', ['value' => (string)$lancamento->versao])
    . $botao([
        'texto' => $gasto ? 'Manter gasto' : 'Manter',
        'variacao' => 'secundario',
        'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus'],
    ])
    . $botao(['texto' => $gasto ? 'Excluir gasto' : 'Excluir', 'variacao' => 'perigo', 'tipo' => 'submit'])
    . $this->Form->end();

echo $this->element('modal', [
    'id' => 'confirmar-excluir',
    'titulo' => $gasto ? 'Excluir este gasto?' : 'Excluir esta movimentação?',
    'conteudo' => $confirmar,
    'vidro' => false,
]);
