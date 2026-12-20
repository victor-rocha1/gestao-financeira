<?php
/**
 * Aviso fixo dentro de um cartão (Figma: aviso da tela de entrada). Não some nem fecha;
 * para aviso que some sozinho, use o Flash (element aviso).
 *
 * Uso: <?= $this->element('aviso_fixo', ['tipo' => 'info', 'titulo' => 'Sua sessão terminou']) ?>
 *
 * @var \App\View\AppView $this
 * @var string $tipo erro, info ou sucesso
 * @var string $titulo
 * @var string|null $texto Linha de apoio, opcional
 */
$icones = ['erro' => 'warning', 'info' => 'check-circle', 'sucesso' => 'check-circle'];
if (!isset($icones[$tipo])) {
    throw new InvalidArgumentException("Tipo de aviso fixo desconhecido: $tipo");
}
$papel = $tipo === 'erro' ? 'alert' : 'status';
?>
<div class="aviso-fixo aviso-fixo--<?= $tipo ?>" role="<?= $papel ?>">
    <?= $this->element('icone', ['nome' => $icones[$tipo], 'preenchido' => true]) ?>
    <div class="aviso-fixo__conteudo">
        <p class="aviso-fixo__titulo"><?= h($titulo) ?></p>
        <?php if (!empty($texto)) : ?>
            <p class="aviso-fixo__texto"><?= h($texto) ?></p>
        <?php endif; ?>
    </div>
</div>
