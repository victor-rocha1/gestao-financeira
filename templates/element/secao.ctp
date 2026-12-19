<?php
/**
 * Cartão de seção (Figma: os blocos de Configurações): um painel com o título do bloco.
 * No celular, vai de ponta a ponta, sem cantos.
 *
 * @var \App\View\AppView $this
 * @var string $id Base dos ids (o título fica em "{id}-titulo")
 * @var string $titulo
 * @var string $conteudo HTML já montado por quem chama (que é responsável pelo h()).
 */
?>
<section class="secao" aria-labelledby="<?= h($id) ?>-titulo">
    <h2 class="secao__titulo" id="<?= h($id) ?>-titulo"><?= h($titulo) ?></h2>
    <div class="secao__corpo"><?= $conteudo ?></div>
</section>
