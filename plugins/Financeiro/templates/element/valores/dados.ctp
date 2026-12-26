<?php
/**
 * Lista de dados de um detalhe: o nome à esquerda e o valor à direita, um por linha.
 *
 * Uso: <?= $this->element('Financeiro.valores/dados', ['dados' => ['Data' => '12 de maio', 'Conta' => 'Inter']]) ?>
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $dados
 */
?>
<dl class="detalhe__dados">
    <?php foreach ($dados as $rotulo => $texto) : ?>
        <div>
            <dt><?= h($rotulo) ?></dt>
            <dd><?= h($texto) ?></dd>
        </div>
    <?php endforeach; ?>
</dl>
