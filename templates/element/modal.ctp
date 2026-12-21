<?php
/**
 * Modal (diálogo). Usa o <dialog> nativo: Esc fecha e o foco fica preso nele.
 *
 * Abrir: um botão com x-data="modal", x-on:click="abrir" e data-modal="{id}".
 *
 * @var \App\View\AppView $this
 * @var string $id
 * @var string $titulo
 * @var string $conteudo HTML já montado por quem chama (que é responsável pelo h()).
 * @var bool $vidro Variação em vidro, só para a navegação (ex.: "Qual perfil abrir?").
 * @var bool $aberto Abre sozinho ao carregar a página (o formulário dele voltou com erro).
 */
$classe = empty($vidro) ? 'modal' : 'modal modal--vidro vidro';
?>
<dialog id="<?= h($id) ?>" class="<?= $classe ?>" aria-labelledby="<?= h($id) ?>-titulo" x-data="modal" x-on:click="fecharFora"<?= empty($aberto) ? '' : ' data-abrir' ?>>
    <div class="modal__caixa">
    <div class="modal__topo">
        <h2 class="modal__titulo" id="<?= h($id) ?>-titulo"><?= h($titulo) ?></h2>
        <button type="button" class="modal__fechar" aria-label="Fechar" x-on:click="fechar">
            <?= $this->element('icone', ['nome' => 'x']) ?>
        </button>
    </div>
    <div class="modal__corpo">
        <?= $conteudo ?>
    </div>
    </div>
</dialog>
