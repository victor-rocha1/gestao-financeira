<?php
/**
 * Detalhe de uma movimentação na gaveta (HU-12; Figma: Co-movimentac-a-o-detalhes,
 * Ce-movimentac-a-o-detalhes e Co-excluir-movimentac-a-o): o valor, os dados, o histórico de
 * alterações, Editar (só o gasto simples) e Excluir, que pede confirmação mostrando o efeito
 * no saldo antes.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $detalhe ListaDeMovimentacoes::detalhe()
 * @var bool $editavel
 * @var int|null $investimento O investimento de um saldo atualizado (HU-23): sai pela tela dele.
 * @var string $lista
 */
use App\Apoio\Formatador;

$lancamento = $detalhe['lancamento'];
$item = $detalhe['item'];
$endereco = $lista . '/' . $lancamento->id;
$gasto = $editavel;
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
    'De quem é' => $item['marca'] ?? 'Meu',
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

    <?php if ($investimento !== null) : ?>
        <p class="formulario__ajuda">É um saldo de investimento: para corrigir, exclua o último saldo na tela do investimento.</p>
        <div class="detalhe__acoes">
            <?= $botao(['texto' => 'Ver investimento', 'variacao' => 'secundario', 'icone' => 'trend-up', 'url' => "/pessoal/investimentos/$investimento"]) ?>
        </div>
    <?php else : ?>
    <?php if (!$editavel) : ?>
        <p class="formulario__ajuda">Para corrigir, exclua e lance de novo.</p>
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
        <?php if ($editavel) : ?>
            <?= $botao(['texto' => 'Editar gasto', 'icone' => 'pencil-simple', 'url' => $endereco . '/editar']) ?>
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

// Saldo de investimento não se exclui aqui: sem a confirmação.
if ($investimento !== null) {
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
