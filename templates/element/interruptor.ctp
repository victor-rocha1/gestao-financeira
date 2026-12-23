<?php
/**
 * Interruptor de uma preferência (Figma: Configurações > Preferências; HU-37): o nome, a
 * descrição e a chave. É um formulário só dele, que envia a escolha contrária à de agora:
 * funciona sem JavaScript.
 *
 * @var \App\View\AppView $this
 * @var string $titulo
 * @var string $descricao
 * @var bool $ligado
 * @var string $url Para onde vai o POST.
 * @var string $campo Nome do campo enviado.
 * @var string $valor O que o toque envia (o contrário do estado de agora).
 */
?>
<?= $this->Form->create(null, ['url' => $url, 'class' => 'interruptor']) ?>
<?= $this->Form->hidden($campo, ['value' => $valor, 'id' => false]) ?>
<button type="submit" class="interruptor__botao" role="switch" aria-checked="<?= $ligado ? 'true' : 'false' ?>" aria-label="<?= h($titulo) ?>">
    <span class="linha__texto">
        <span class="linha__titulo"><?= h($titulo) ?></span>
        <span class="linha__descricao"><?= h($descricao) ?></span>
    </span>
    <span class="interruptor__chave" aria-hidden="true"></span>
</button>
<?= $this->Form->end() ?>
