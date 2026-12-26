<?php
/**
 * Lançar entrada ou retirada da empresa (HU-33 F2 e F3; Figma: Co-vr-lanc-ar-entrada,
 * Co-vr-lanc-ar-retirada e as versões do celular).
 *
 * Entrada: "O que entrou?" com as categorias de entrada e o chip "Aporte do sócio" (que sai de
 * uma conta do Pessoal). Retirada: sai de uma conta da empresa e entra numa do Pessoal; não é
 * gasto. Embaixo, o Livre no caixa de agora; o aviso de salvo mostra o de depois.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\MovimentoForm|\Financeiro\Form\SocioForm $form
 * @var string $aba entrada ou retirada.
 * @var \Cake\I18n\Date $hoje
 * @var string $chave
 * @var string $voltar
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int}> $contas
 * @var array<int, string> $contasDoPessoal
 * @var list<\Financeiro\Model\Entity\Categoria> $entradas
 * @var int $livre
 */
use App\Apoio\Formatador;
use Cake\Core\Configure;
use VR\Controller\LancamentosController;

$empresa = (string)Configure::read('identidade.empresa.nome');
$opcoesDeConta = [];
foreach ($contas as $item) {
    $opcoesDeConta[$item['conta']->id] = $item['conta']->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
}
$escolhida = (string)$form->getData('categoria_id');
$opcoesDeEntrada = [];
foreach ($entradas as $categoria) {
    $opcoesDeEntrada[(string)$categoria->id] = $categoria->nome;
}
$opcoesDeEntrada[LancamentosController::APORTE] = 'Aporte do sócio';
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, ['url' => '/vr/lancar/' . $aba, 'class' => 'lancar movimentar', 'novalidate' => true]) ?>
    <?= $this->Form->hidden('chave_envio', ['value' => $chave]) ?>
    <?= $this->Form->hidden('voltar', ['value' => $voltar]) ?>
    <?= $this->element('navegacao/abas_lancar', ['aba' => $aba]) ?>

    <?= $this->element('valor_grande', [
        'nome' => 'valor',
        'rotulo' => 'Valor',
        'valor' => (string)$form->getData('valor'),
        'erro' => $this->Form->primeiroErro($form, 'valor'),
        'autofocus' => true,
    ]) ?>

    <?php if ($aba === 'entrada') : ?>
        <fieldset class="movimentar__escolha">
            <legend class="campo__rotulo">O que entrou?</legend>
            <div class="chips">
                <?php foreach ($opcoesDeEntrada as $valor => $rotulo) : ?>
                    <label class="chip"><input type="radio" class="chip__radio" name="categoria_id" value="<?= h((string)$valor) ?>"<?= $escolhida === (string)$valor ? ' checked' : '' ?>> <?= h($rotulo) ?></label>
                <?php endforeach; ?>
            </div>
            <?php if ($this->Form->primeiroErro($form, 'categoria_id')) : ?>
                <p class="campo__erro"><?= h($this->Form->primeiroErro($form, 'categoria_id')) ?></p>
            <?php endif; ?>
        </fieldset>
    <?php endif; ?>

    <?= $this->Form->control('conta_id', [
        'type' => 'select',
        'label' => $aba === 'entrada' ? 'Entrou em' : 'Sai da ' . $empresa,
        'options' => $opcoesDeConta,
        'empty' => count($opcoesDeConta) > 1 ? 'Escolha a conta' : false,
        'required' => false,
    ]) ?>

    <?= $this->Form->control('pessoal_conta_id', [
        'type' => 'select',
        'label' => $aba === 'entrada' ? 'Sai do Pessoal (só no aporte)' : 'Entra no Pessoal',
        'options' => $contasDoPessoal,
        'empty' => 'Escolha a conta',
        'required' => false,
    ]) ?>

    <?= $this->element('Financeiro.campos/campo_descricao', ['exemplo' => 'Algo para lembrar depois']) ?>
    <?= $this->element('Financeiro.campos/campo_data', ['hoje' => $hoje]) ?>

    <?php if ($aba === 'retirada') : ?>
        <div class="aviso aviso--info" role="note">
            <?= $this->element('icone', ['nome' => 'info', 'preenchido' => true]) ?>
            <p class="aviso__mensagem"><strong>Não é gasto da empresa.</strong> Sai do caixa da <?= h($empresa) ?> e entra no seu perfil Pessoal.</p>
        </div>
    <?php endif; ?>

    <?= $this->element('Financeiro.formularios/livre_depois', ['rotulo' => 'Livre na ' . $empresa . ' depois de salvar', 'livre' => $livre, 'sinal' => $aba === 'entrada' ? 1 : -1]) ?>

    <div class="lancar__acoes">
        <a class="botao botao--secundario" href="<?= $this->Url->build($voltar) ?>">Cancelar</a>
        <button type="submit" class="botao botao--principal"><?= h($aba === 'entrada' ? 'Salvar entrada' : 'Salvar retirada') ?></button>
    </div>
<?= $this->Form->end() ?>
</div>
