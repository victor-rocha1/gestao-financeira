<?php
/**
 * Recebi de volta (HU-36), na gaveta de Movimentações: o estorno da loja ou o reembolso de um
 * gasto seu, que abate a categoria, ou a pessoa com quem o gasto foi dividido devolvendo a parte
 * dela, que abate o que ela deve. Nenhum dos dois conta como receita.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\DevolucaoForm $form
 * @var \Cake\I18n\Date $hoje
 * @var string $acao Endereço do envio.
 * @var string $voltar Para onde o Cancelar leva.
 * @var string $chave A chave do envio.
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int}> $contas Bancos e carteira ativos.
 * @var \Financeiro\Model\Entity\Conta|null $pessoa Com quem o gasto foi dividido.
 * @var int $deve O que a pessoa ainda deve.
 * @var int $suaParte A sua parte do gasto.
 * @var bool $noCartao Se é uma compra no cartão.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\GravarLancamento;
use Financeiro\Form\DevolucaoForm;

$erro = fn(string $campo): ?string => ($form->getErrors()[$campo] ?? []) === [] ? null : (string)current($form->getErrors()[$campo]);
$onde = $noCartao ? [DevolucaoForm::NO_CARTAO => 'No cartão, na fatura aberta'] : [];
foreach ($contas as $item) {
    $onde[$item['conta']->id] = $item['conta']->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
}
$quem = [DevolucaoForm::LOJA => 'A loja ou quem me reembolsou'];
if ($pessoa !== null) {
    $quem[$pessoa->id] = $pessoa->nome . ', a parte dela';
}
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, [
    'url' => $acao,
    'class' => 'lancar movimentar',
    'novalidate' => true,
    'x-data' => 'movimentarConta',
]) ?>
    <?= $this->Form->hidden('chave_envio', ['value' => $chave]) ?>
    <?= $this->Form->control('quem', [
        'type' => 'select',
        'label' => 'Quem devolveu',
        'options' => $quem,
        'required' => false,
    ]) ?>
    <?= $this->element('valor_grande', [
        'nome' => 'valor',
        'rotulo' => 'Valor',
        'valor' => (string)$form->getData('valor'),
        'erro' => $erro('valor'),
        'autofocus' => true,
    ]) ?>
    <p class="formulario__ajuda">
        <?= h('Da loja, até ' . Formatador::formatarMoeda($suaParte) . ': abate a categoria do gasto.') ?>
        <?php if ($pessoa !== null) : ?>
            <?= h(sprintf('De %s, até %s: abate o que ela deve.', $pessoa->nome, Formatador::formatarMoeda(max(0, $deve)))) ?>
        <?php endif; ?>
    </p>
    <?= $this->Form->control('onde', [
        'type' => 'select',
        'label' => 'Onde o dinheiro entrou',
        'options' => $onde,
        'empty' => 'Escolha',
        'required' => false,
    ]) ?>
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

    <div class="lancar__acoes">
        <a class="botao botao--secundario" href="<?= h($this->Url->build($voltar)) ?>">Cancelar</a>
        <button type="submit" class="botao botao--principal">Salvar devolução</button>
    </div>
<?= $this->Form->end() ?>
</div>
