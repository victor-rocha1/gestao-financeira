<?php
/**
 * Estado vazio: diz o que vai aparecer ali (página Design, Estados e privacidade).
 * A primeira ação, quando a tela tiver uma, entra em `acao`.
 *
 * @var \App\View\AppView $this
 * @var string $titulo
 * @var string $texto
 * @var string|null $acao HTML do botão (Contas bancárias: "Cadastrar conta"). Quem chama é
 *   responsável pelo h().
 */
?>
<section class="estado-vazio">
    <p class="estado-vazio__titulo"><?= h($titulo) ?></p>
    <p class="estado-vazio__texto"><?= h($texto) ?></p>
    <?php if (!empty($acao)) : ?>
    <div class="estado-vazio__acao"><?= $acao ?></div>
    <?php endif; ?>
</section>
