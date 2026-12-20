<?php
/**
 * Cartão de seção (Figma: os blocos de Configurações): um painel com o título do bloco.
 * No celular, vai de ponta a ponta, sem cantos.
 *
 * @var \App\View\AppView $this
 * @var string $id Base dos ids (o título fica em "{id}-titulo")
 * @var string $titulo
 * @var string $conteudo HTML já montado por quem chama (que é responsável pelo h()).
 * @var string|null $complemento HTML à direita do título, como um botão (Figma: "Ver entradas e
 *   retiradas"). Quem chama é responsável pelo h().
 * @var string|null $descricao Texto embaixo do título (Figma: "Usadas em Movimentar conta, Entrada.").
 */
$cabecalho = '<h2 class="secao__titulo" id="' . h($id) . '-titulo">' . h($titulo) . '</h2>';
if (!empty($descricao)) {
    $cabecalho = '<div class="secao__nome">' . $cabecalho . '<p class="secao__descricao">' . h($descricao) . '</p></div>';
}
?>
<section class="secao" aria-labelledby="<?= h($id) ?>-titulo">
    <?php if (!empty($complemento) || !empty($descricao)) : ?>
    <div class="secao__cabecalho"><?= $cabecalho ?><?= $complemento ?? '' ?></div>
    <?php else : ?>
    <?= $cabecalho ?>
    <?php endif; ?>
    <div class="secao__corpo"><?= $conteudo ?></div>
</section>
