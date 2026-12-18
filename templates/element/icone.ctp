<?php
/**
 * Ícone Phosphor. Único lugar que desenha ícones.
 *
 * Uso: <?= $this->element('icone', ['nome' => 'house']) ?>
 *
 * @var \App\View\AppView $this
 * @var string $nome Nome do ícone Phosphor (ex.: house, shopping-cart).
 * @var bool $preenchido Versão preenchida no lugar do contorno em negrito.
 */
if (!isset($nome) || !is_string($nome) || !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $nome)) {
    throw new InvalidArgumentException('Nome de ícone inválido.');
}
$estilo = empty($preenchido) ? 'ph-bold' : 'ph-fill';
?>
<i class="<?= $estilo ?> ph-<?= $nome ?>" aria-hidden="true"></i>
