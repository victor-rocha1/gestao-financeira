<?php
/**
 * Escolha entre poucas opções que precisam de explicação: um cartão por opção, com o nome e o
 * que ela é. São botões de rádio: funciona pelo teclado e sem JavaScript.
 *
 * Uso, dentro de um formulário aberto:
 *   $this->element('escolha', ['nome' => 'tipo', 'rotulo' => 'Tipo', 'opcoes' => ['banco' => ['rotulo' => 'Banco', 'ajuda' => 'Conta corrente']]])
 *
 * @var \App\View\AppView $this
 * @var string $nome Nome do campo.
 * @var string $rotulo
 * @var array<string, array{rotulo: string, ajuda: string}> $opcoes
 * @var string|null $aoTrocar Nome da função do Alpine chamada na troca.
 */
$atual = $this->Form->getSourceValue($nome);
$atual = is_string($atual) && isset($opcoes[$atual]) ? $atual : (string)array_key_first($opcoes);
$comErro = $this->Form->isFieldError($nome);
?>
<fieldset class="escolha<?= $comErro ? ' campo--erro' : '' ?>">
    <legend class="campo__rotulo"><?= h($rotulo) ?></legend>
    <div class="escolha__opcoes">
        <?php foreach ($opcoes as $valor => $opcao) : ?>
        <label class="escolha__opcao">
            <input type="radio" name="<?= h($nome) ?>" value="<?= h($valor) ?>"<?= $valor === $atual ? ' checked' : '' ?><?= !empty($aoTrocar) ? ' x-on:change="' . h($aoTrocar) . '"' : '' ?>>
            <span class="escolha__texto">
                <span class="escolha__rotulo"><?= h($opcao['rotulo']) ?></span>
                <span class="escolha__ajuda"><?= h($opcao['ajuda']) ?></span>
            </span>
        </label>
        <?php endforeach; ?>
    </div>
    <?= $comErro ? $this->Form->error($nome) : '' ?>
</fieldset>
