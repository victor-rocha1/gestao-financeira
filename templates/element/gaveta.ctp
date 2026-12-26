<?php
/**
 * Gaveta (Figma: Co-movimentac-a-o-detalhes e Co-movimentac-a-o-editar): painel à direita, por
 * cima da tela; no celular, ocupa a tela. É um <dialog> já aberto pelo servidor: sem JavaScript
 * aparece por cima e o Fechar é um link; com JavaScript vira modal (foco preso, Esc fecha).
 *
 * @var \App\View\AppView $this
 * @var string $id
 * @var string $titulo
 * @var string $conteudo HTML já montado por quem chama (que é responsável pelo h()).
 * @var string $fechar Endereço do Fechar (a tela de baixo).
 */
// Já sai escapado do build().
$fechar = $this->Url->build($fechar);
?>
<dialog id="<?= h($id) ?>" class="gaveta" open aria-labelledby="<?= h($id) ?>-titulo" x-data="gaveta" data-fechar="<?= $fechar ?>" x-on:cancel="fechar" x-on:click="fecharFora">
    <div class="gaveta__caixa">
        <div class="gaveta__topo">
            <h2 class="gaveta__titulo" id="<?= h($id) ?>-titulo"><?= h($titulo) ?></h2>
            <a class="modal__fechar" href="<?= $fechar ?>" aria-label="Fechar"><?= $this->element('icone', ['nome' => 'x']) ?></a>
        </div>
        <?= $conteudo ?>
    </div>
</dialog>
