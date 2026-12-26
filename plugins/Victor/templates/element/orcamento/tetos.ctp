<?php
/**
 * Definir tetos: o formulário da gaveta do Orçamento.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $tetos OrcamentoDoMes::camposDosTetos()
 */
?>
<?= $this->Form->create(null, ['url' => '/pessoal/orcamento/tetos', 'class' => 'tetos', 'novalidate' => true]) ?>
    <?= $this->element('campos/campos_tetos', ['tetos' => $tetos]) ?>
    <div class="tetos__acoes lancar__acoes">
        <a class="botao botao--secundario" href="/pessoal/orcamento">Cancelar</a>
        <button type="submit" class="botao botao--principal">Salvar tetos</button>
    </div>
<?= $this->Form->end() ?>
