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
 * @var \Cake\I18n\Date $hoje
 * @var string $chave
 * @var array<string, mixed> $resumo SaldosDasContas::resumo()
 * @var list<\Financeiro\Model\Entity\Categoria> $entradas
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\GravarLancamento;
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
            'variacao' => 'principal',
            'imagem' => null,
            'tipo' => 'button',
            'desativado' => false,
            'carregando' => false,
            'atributos' => [],
        ]),
    ]);

    return;
}

$abas = ['transferir' => 'Transferir', 'entrada' => 'Entrada', 'retirada' => 'Retirada', 'ajustar' => 'Ajustar saldo'];
// No celular, o nome que cabe (Figma: Ce-conta-transfere-ncia).
$curtos = ['ajustar' => 'Ajuste'];
$botoes = ['transferir' => 'Salvar transferência', 'entrada' => 'Salvar entrada', 'retirada' => 'Salvar retirada', 'ajustar' => 'Ajustar saldo'];
$erro = fn(string $campo): ?string => ($form->getErrors()[$campo] ?? []) === [] ? null : (string)current($form->getErrors()[$campo]);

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
$campoData = fn(): string => $this->Form->control('data', [
    'type' => 'date',
    'label' => 'Data',
    'max' => $hoje->format('Y-m-d'),
    'min' => (new Date(GravarLancamento::INICIO))->format('Y-m-d'),
    'required' => false,
]);
$campoDescricao = fn(): string => $this->Form->control('descricao', [
    'label' => 'Descrição (opcional)',
    'placeholder' => 'Algo para lembrar depois',
    'maxlength' => 160,
    'autocomplete' => 'off',
    'required' => false,
]);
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
$erroDosChips = fn(string $campo): string => $erro($campo) ? '<p class="campo__erro">' . h($erro($campo)) . '</p>' : '';
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, [
    'url' => "$lista/movimentar/$aba",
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

    <nav class="abas" aria-label="Tipo de movimentação">
        <?php foreach ($abas as $chaveDaAba => $rotulo) : ?>
            <a class="abas__aba" href="<?= h($this->Url->build("$lista/movimentar/$chaveDaAba")) ?>" aria-label="<?= h($rotulo) ?>"<?= $chaveDaAba === $aba ? ' aria-current="page"' : '' ?>>
                <span class="abas__rotulo"><?= h($rotulo) ?></span>
                <?php if (isset($curtos[$chaveDaAba])) : ?>
                    <span class="abas__curto" aria-hidden="true"><?= h($curtos[$chaveDaAba]) ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($aba === 'ajustar') : ?>
        <?= $conta('conta_id', 'Conta') ?>
        <?= $this->element('valor_grande', [
            'nome' => 'saldo',
            'rotulo' => 'Saldo no aplicativo do banco',
            'valor' => (string)$form->getData('saldo'),
            'erro' => $erro('saldo'),
            'autofocus' => true,
        ]) ?>
        <?= $this->Form->control('motivo', [
            'type' => 'select',
            'label' => 'Motivo da diferença',
            'options' => array_combine(MovimentoForm::MOTIVOS, MovimentoForm::MOTIVOS),
            'empty' => 'Escolha o motivo',
            'required' => false,
        ]) ?>
        <?= $campoDescricao() ?>
    <?php else : ?>
        <?= $this->element('valor_grande', [
            'nome' => 'valor',
            'rotulo' => 'Valor',
            'valor' => (string)$form->getData('valor'),
            'erro' => $erro('valor'),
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
                <?= $erroDosChips('destino_id') ?>
            </fieldset>
            <?= $this->Form->control('de_quem', ['type' => 'select', 'label' => 'De quem é', 'options' => $deQuem, 'required' => false]) ?>
        <?php endif; ?>

        <?= $campoData() ?>
        <?= $campoDescricao() ?>
    <?php endif; ?>

    <div class="como-fica" data-como-fica hidden>
        <p class="como-fica__titulo" data-titulo></p>
        <ul class="como-fica__linhas" data-linhas></ul>
        <p class="como-fica__nota" data-nota></p>
    </div>

    <div class="lancar__acoes">
        <a class="botao botao--secundario" href="<?= h($this->Url->build($lista)) ?>">Cancelar</a>
        <button type="submit" class="botao botao--principal"><?= h($botoes[$aba]) ?></button>
    </div>
<?= $this->Form->end() ?>
</div>
