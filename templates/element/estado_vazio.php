<?php
/**
 * Estado vazio: diz o que vai aparecer ali (página Design, Estados e privacidade).
 * A primeira ação entra como parâmetro quando a tela tiver uma.
 *
 * @var \App\View\AppView $this
 * @var string $titulo
 * @var string $texto
 */
?>
<section class="estado-vazio">
    <p class="estado-vazio__titulo"><?= h($titulo) ?></p>
    <p class="estado-vazio__texto"><?= h($texto) ?></p>
</section>
