<?php
/**
 * Editar transferência, entrada, retirada, ajuste, aplicação e resgate na gaveta de
 * Movimentações (HU-36). Os mesmos campos das abas de Movimentar conta (HU-10) e de Aplicar e
 * resgatar (HU-24), sem o quadro "Como fica". A aplicação e a conta do ajuste não mudam: aparecem
 * só para ler. No ajuste, o saldo é o do aplicativo do banco hoje, e a descrição leva o motivo.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\MovimentoForm|\Financeiro\Form\AplicacaoForm $form
 * @var string $forma transferir, entrada, retirada, ajustar, aplicar ou resgatar.
 * @var \Cake\I18n\Date $hoje
 * @var string $acao Endereço do envio.
 * @var int $versao
 * @var string $voltar Para onde o Cancelar leva.
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int}> $contas Bancos e carteira ativos.
 * @var list<\Financeiro\Model\Entity\Conta> $pessoas
 * @var list<\Financeiro\Model\Entity\Categoria> $entradas
 * @var string|null $aplicacao O nome da aplicação do aporte ou do resgate.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\TipoConta;
use Financeiro\Form\MovimentoForm;

$erro = fn(string $campo): ?string => ($form->getErrors()[$campo] ?? []) === [] ? null : (string)current($form->getErrors()[$campo]);
$opcoesDeConta = [];
$carteiras = [];
foreach ($contas as $item) {
    $opcoesDeConta[$item['conta']->id] = $item['conta']->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
    if ($item['conta']->tipo === TipoConta::Carteira->value) {
        $carteiras[$item['conta']->id] = $item['conta']->nome;
    }
}
$nomesDasPessoas = [];
foreach ($pessoas as $pessoa) {
    $nomesDasPessoas[$pessoa->id] = $pessoa->nome;
}
$conta = fn(string $campo, string $rotulo): string => $this->Form->control($campo, [
    'type' => 'select',
    'label' => $rotulo,
    'options' => $opcoesDeConta,
    'empty' => 'Escolha a conta',
    'required' => false,
]);
$leitura = fn(string $rotulo, string $texto): string => '<div class="campo"><span class="campo__rotulo">' . h($rotulo) . '</span>'
    . '<p class="compra__fixo">' . h($texto) . '</p></div>';
$deQuem = fn(): string => $this->Form->control('de_quem', [
    'type' => 'select',
    'label' => 'De quem é',
    'options' => [MovimentoForm::MEU => 'Meu'] + $nomesDasPessoas,
    'required' => false,
]);
$botoes = [
    'transferir' => 'transferência',
    'entrada' => 'entrada',
    'retirada' => 'retirada',
    'ajustar' => 'ajuste',
    'aplicar' => 'aplicação',
    'resgatar' => 'resgate',
];
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, [
    'url' => $acao,
    'class' => 'lancar movimentar',
    'novalidate' => true,
    'x-data' => 'movimentarConta',
    'x-on:change' => 'atualizar',
    'data-aba' => $forma,
]) ?>
    <?= $this->Form->hidden('versao', ['value' => (string)$versao]) ?>

    <?php if ($forma === 'ajustar') : ?>
        <?= $leitura('Conta', (string)($opcoesDeConta[(int)$form->getData('conta_id')] ?? '')) ?>
        <?= $this->element('valor_grande', [
            'nome' => 'saldo',
            'rotulo' => 'Saldo no aplicativo do banco',
            'valor' => (string)$form->getData('saldo'),
            'erro' => $erro('saldo'),
            'autofocus' => true,
        ]) ?>
        <p class="formulario__ajuda">O ajuste é a diferença entre este saldo e o do sistema sem ele.</p>
        <?= $this->Form->control('descricao', [
            'label' => 'Motivo e descrição',
            'maxlength' => 160,
            'autocomplete' => 'off',
            'required' => false,
        ]) ?>
    <?php else : ?>
        <?php if ($aplicacao !== null) : ?>
            <?= $leitura('Aplicação', $aplicacao) ?>
        <?php endif; ?>
        <?= $this->element('valor_grande', [
            'nome' => 'valor',
            'rotulo' => 'Valor',
            'valor' => (string)$form->getData('valor'),
            'erro' => $erro('valor'),
            'autofocus' => true,
        ]) ?>
        <?php if ($forma === 'transferir') : ?>
            <?= $conta('origem_id', 'De') ?>
            <?= $conta('destino_id', 'Para') ?>
        <?php elseif ($forma === 'entrada') : ?>
            <?= $conta('conta_id', 'Em qual conta entrou') ?>
            <?= $deQuem() ?>
            <div data-so-meu>
                <?= $this->Form->control('categoria_id', [
                    'type' => 'select',
                    'label' => 'O que entrou?',
                    'options' => array_combine(
                        array_map(fn($categoria): int => $categoria->id, $entradas),
                        array_map(fn($categoria): string => $categoria->nome, $entradas),
                    ) ?: [],
                    'empty' => 'Escolha',
                    'required' => false,
                ]) ?>
            </div>
        <?php elseif ($forma === 'retirada') : ?>
            <?= $conta('conta_id', 'De qual conta saiu') ?>
            <?= $deQuem() ?>
            <?= $this->Form->control('destino_id', [
                'type' => 'select',
                'label' => 'Para onde foi',
                'options' => ($carteiras === [] ? [] : ['Carteira' => $carteiras]) + ($nomesDasPessoas === [] ? [] : ['Entregue a' => $nomesDasPessoas]),
                'empty' => 'Escolha',
                'required' => false,
            ]) ?>
        <?php else : ?>
            <?= $conta('conta_id', $forma === 'aplicar' ? 'De qual conta saiu' : 'Para qual conta voltou') ?>
        <?php endif; ?>
        <?= $this->Form->control('data', [
            'type' => 'date',
            'label' => 'Data',
            'max' => $hoje->format('Y-m-d'),
            'min' => (new Date(GravarLancamento::INICIO))->format('Y-m-d'),
            'required' => false,
        ]) ?>
        <?= $this->Form->control('descricao', [
            'label' => 'Descrição (opcional)',
            'maxlength' => 160,
            'autocomplete' => 'off',
            'required' => false,
        ]) ?>
        <p class="formulario__ajuda">Se mudar a conta, o valor volta para a antiga.</p>
    <?php endif; ?>

    <div class="lancar__acoes">
        <a class="botao botao--secundario" href="<?= h($this->Url->build($voltar)) ?>">Cancelar</a>
        <button type="submit" class="botao botao--principal"><?= h('Salvar ' . $botoes[$forma]) ?></button>
    </div>
<?= $this->Form->end() ?>
</div>
