<?php
/**
 * Movimentar conta (HU-10; Figma: Co-conta-transfere-ncia, Co-conta-entrada, Co-conta-retirada,
 * Co-conta-ajuste-de-saldo e Ce-conta-transfere-ncia).
 *
 * Uma aba por endereço (links: funcionam sem JavaScript). O quadro "Como fica" mostra antes e
 * depois; quem calcula é o Alpine `movimentarConta`, com os saldos em `data-contas`.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\MovimentoForm $form
 * @var string $aba
 * @var int|null $escolhida A conta que veio do extrato.
 * @var \Cake\I18n\Date $hoje
 * @var string $chave
 * @var array<string, mixed> $resumo SaldosDasContas::resumo()
 * @var list<\Financeiro\Model\Entity\Categoria> $entradas
 */
use App\Apoio\Formatador;
use Financeiro\Enum\TipoConta;
use Financeiro\Form\MovimentoForm;

$lista = '/pessoal/contas-bancarias';
if ($resumo['contas'] === []) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Cadastre uma conta antes de movimentar.',
        'texto' => 'Transferências, entradas e retiradas saem de um banco ou da carteira.',
        'acao' => $this->element('botao', [
            'texto' => 'Cadastrar conta',
            'icone' => 'plus',
            'url' => "$lista/nova",
        ]),
    ]);

    return;
}

$consulta = $escolhida === null ? '' : "?conta=$escolhida";
$abas = [
    'transferir' => ['Transferir', "$lista/movimentar/transferir$consulta"],
    'entrada' => ['Entrada', "$lista/movimentar/entrada$consulta"],
    'retirada' => ['Retirada', "$lista/movimentar/retirada$consulta"],
    // No celular, o nome que cabe (Figma: Ce-conta-transfere-ncia).
    'ajustar' => ['Ajustar saldo', "$lista/movimentar/ajustar$consulta", 'Ajuste'],
];
$botoes = ['transferir' => 'Salvar transferência', 'entrada' => 'Salvar entrada', 'retirada' => 'Salvar retirada', 'ajustar' => 'Ajustar saldo'];

// Saldos para o "Como fica": por conta, o saldo e o que cada pessoa tem guardado nela.
$contas = [];
$opcoesDeConta = [];
$carteiras = [];
foreach ($resumo['contas'] as $item) {
    $conta = $item['conta'];
    $contas[$conta->id] = ['nome' => $conta->nome, 'saldo' => $item['saldo'], 'pessoas' => []];
    $opcoesDeConta[$conta->id] = $conta->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
    if ($conta->tipo === TipoConta::Carteira->value) {
        $carteiras[] = $conta;
    }
}
$pessoas = [];
foreach ($resumo['pessoas'] as $pessoa) {
    $pessoas[$pessoa['conta']->id] = $pessoa['conta']->nome;
    foreach ($pessoa['guardado'] as $onde) {
        if (isset($contas[$onde['conta']->id])) {
            $contas[$onde['conta']->id]['pessoas'][$pessoa['conta']->id] = $onde['valor'];
        }
    }
}
$deQuem = [MovimentoForm::MEU => 'Meu'] + $pessoas;
$conta = fn(string $campo, string $rotulo): string => $this->Form->control($campo, [
    'type' => 'select',
    'label' => $rotulo,
    'options' => $opcoesDeConta,
    'empty' => count($opcoesDeConta) > 1 ? 'Escolha a conta' : false,
    'required' => false,
]);
// Rádios como chips: a escolha de verdade, também sem JavaScript.
$chips = function (string $campo, array $opcoes) use ($form): string {
    $escolhido = (string)$form->getData($campo);
    $html = '<div class="chips">';
    foreach ($opcoes as $valor => $rotulo) {
        $html .= '<label class="chip"><input type="radio" class="chip__radio" name="' . h($campo) . '" value="' . h((string)$valor) . '"'
            . ($escolhido === (string)$valor ? ' checked' : '') . '> ' . h($rotulo) . '</label>';
    }

    return $html . '</div>';
};
$erroDosChips = fn(string $campo): string => $this->Form->primeiroErro($form, $campo) ? '<p class="campo__erro">' . h($this->Form->primeiroErro($form, $campo)) . '</p>' : '';
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, [
    'url' => "$lista/movimentar/$aba$consulta",
    'class' => 'lancar movimentar',
    'novalidate' => true,
    'x-data' => 'movimentarConta',
    'x-on:input' => 'atualizar',
    'x-on:change' => 'atualizar',
    'data-aba' => $aba,
    'data-contas' => json_encode($contas, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR),
    'data-pessoas' => json_encode($pessoas, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR),
]) ?>
    <?= $this->Form->hidden('chave_envio', ['value' => $chave]) ?>

    <?= $this->element('Financeiro.navegacao/abas', ['nome' => 'Tipo de movimentação', 'aba' => $aba, 'abas' => $abas]) ?>

    <?php if ($aba === 'ajustar') : ?>
        <?= $conta('conta_id', 'Conta') ?>
        <?= $this->element('valor_grande', [
            'nome' => 'saldo',
            'rotulo' => 'Saldo no aplicativo do banco',
            'valor' => (string)$form->getData('saldo'),
            'erro' => $this->Form->primeiroErro($form, 'saldo'),
            'autofocus' => true,
        ]) ?>
        <?= $this->Form->control('motivo', [
            'type' => 'select',
            'label' => 'Motivo da diferença',
            'options' => array_combine(MovimentoForm::MOTIVOS, MovimentoForm::MOTIVOS),
            'empty' => 'Escolha o motivo',
            'required' => false,
        ]) ?>
        <?= $this->element('Financeiro.campos/campo_descricao', ['exemplo' => 'Algo para lembrar depois']) ?>
    <?php else : ?>
        <?= $this->element('valor_grande', [
            'nome' => 'valor',
            'rotulo' => 'Valor',
            'valor' => (string)$form->getData('valor'),
            'erro' => $this->Form->primeiroErro($form, 'valor'),
            'autofocus' => true,
        ]) ?>

        <?php if ($aba === 'transferir') : ?>
            <?= $conta('origem_id', 'Sai de') ?>
            <?= $conta('destino_id', 'Vai para') ?>
        <?php elseif ($aba === 'entrada') : ?>
            <?php if ($entradas !== []) : ?>
                <fieldset class="movimentar__escolha" data-so-meu>
                    <legend class="campo__rotulo">O que entrou?</legend>
                    <?= $chips('categoria_id', array_column(array_map(fn($categoria): array => ['id' => $categoria->id, 'nome' => $categoria->nome], $entradas), 'nome', 'id')) ?>
                    <?= $erroDosChips('categoria_id') ?>
                </fieldset>
            <?php endif; ?>
            <?= $conta('conta_id', 'Entrou em') ?>
            <?= $this->Form->control('de_quem', ['type' => 'select', 'label' => 'De quem é o dinheiro', 'options' => $deQuem, 'required' => false]) ?>
        <?php else : ?>
            <?= $conta('conta_id', 'Saiu de') ?>
            <?php
            $destinos = [];
            foreach ($carteiras as $carteira) {
                $destinos[$carteira->id] = count($carteiras) === 1 ? 'Minha carteira' : $carteira->nome;
            }
            foreach ($pessoas as $id => $nome) {
                $destinos[$id] = 'Entregue a ' . $nome;
            }
            ?>
            <fieldset class="movimentar__escolha">
                <legend class="campo__rotulo">Para onde foi?</legend>
                <?= $chips('destino_id', $destinos) ?>
                <?php if ($carteiras === []) : ?>
                    <p class="formulario__ajuda">Ficou com o dinheiro na mão? <a href="<?= $this->Url->build("$lista/nova") ?>">Cadastre uma carteira</a> para ele aparecer aqui.</p>
                <?php endif; ?>
                <?= $erroDosChips('destino_id') ?>
            </fieldset>
            <?= $this->Form->control('de_quem', ['type' => 'select', 'label' => 'De quem é', 'options' => $deQuem, 'required' => false]) ?>
        <?php endif; ?>

        <?= $this->element('Financeiro.campos/campo_data', ['hoje' => $hoje]) ?>
        <?= $this->element('Financeiro.campos/campo_descricao', ['exemplo' => 'Algo para lembrar depois']) ?>
    <?php endif; ?>

    <?= $this->element('Financeiro.formularios/como_fica') ?>

    <div class="lancar__acoes">
        <a class="botao botao--secundario" href="<?= $this->Url->build($lista) ?>">Cancelar</a>
        <button type="submit" class="botao botao--principal"><?= h($botoes[$aba]) ?></button>
    </div>
<?= $this->Form->end() ?>
</div>
