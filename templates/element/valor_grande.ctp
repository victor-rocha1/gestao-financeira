<?php
/**
 * Valor grande em reais, o primeiro campo dos formulários de dinheiro (Lançar e Movimentar
 * conta). A máscara "1.234,56" vem do Alpine (`mascararValor`) do formulário que o usa.
 *
 * Uso: <?= $this->element('valor_grande', ['nome' => 'valor', 'rotulo' => 'Valor', 'valor' => '', 'erro' => null, 'autofocus' => true]) ?>
 *
 * @var \App\View\AppView $this
 * @var string $nome Nome e id do campo.
 * @var string $rotulo
 * @var string $valor O que foi digitado.
 * @var string|null $erro Mensagem de validação.
 * @var bool $autofocus
 */
$id = str_replace('_', '-', $nome);
?>
<div class="campo valor-grande<?= $erro ? ' campo--erro' : '' ?>">
    <label class="campo__rotulo" for="<?= h($id) ?>"><?= h($rotulo) ?></label>
    <span class="valor-grande__linha">
        <span class="valor-grande__moeda" aria-hidden="true">R$</span>
        <input type="text" id="<?= h($id) ?>" name="<?= h($nome) ?>" class="valor-grande__campo" inputmode="decimal" autocomplete="off"
            placeholder="0,00"<?= $autofocus ? ' autofocus="autofocus"' : '' ?> value="<?= h($valor) ?>"
            x-on:input="mascararValor"<?= $erro ? ' aria-invalid="true" aria-describedby="' . h($id) . '-erro"' : '' ?>>
    </span>
    <?php if ($erro) : ?>
        <p class="campo__erro" id="<?= h($id) ?>-erro"><?= h($erro) ?></p>
    <?php endif; ?>
</div>
