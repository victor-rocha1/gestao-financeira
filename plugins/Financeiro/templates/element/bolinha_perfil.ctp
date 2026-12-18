<?php
/**
 * Bolinha do perfil (Figma: Perfis). Não conhece nenhum perfil:
 * quem chama passa o nome e a imagem, vindos da identidade.
 *
 * @var \App\View\AppView $this
 * @var string $nome Nome do perfil, lido pelo leitor de tela
 * @var string|null $imagem Caminho em webroot (ex.: img/logo.svg)
 * @var string $icone Ícone quando não há imagem (padrão: user)
 */
?>
<span class="bolinha-perfil" role="img" aria-label="<?= h($nome) ?>">
    <?php if (!empty($imagem)) : ?>
        <img src="<?= h($this->Url->assetUrl($imagem)) ?>" alt="">
    <?php else : ?>
        <?= $this->element('icone', ['nome' => $icone ?? 'user']) ?>
    <?php endif; ?>
</span>
