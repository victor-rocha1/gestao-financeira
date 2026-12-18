<?php
/**
 * Bolinha do perfil (Figma: Perfis). Não conhece nenhum perfil:
 * quem chama passa o nome e a imagem, vindos da identidade.
 *
 * @var \App\View\AppView $this
 * @var string $nome Nome do perfil, lido pelo leitor de tela
 * @var string|null $imagem Caminho em webroot (ex.: img/logo.svg)
 * @var string $icone Ícone quando não há imagem (padrão: user)
 * @var bool $decorativa Sem nome para o leitor de tela, quando o nome já está ao lado
 */
?>
<span class="bolinha-perfil"<?= empty($decorativa) ? ' role="img" aria-label="' . h($nome) . '"' : ' aria-hidden="true"' ?>>
    <?php if (!empty($imagem)) : ?>
        <img src="<?= h($this->Url->assetUrl($imagem)) ?>" alt="">
    <?php else : ?>
        <?= $this->element('icone', ['nome' => $icone ?? 'user', 'preenchido' => true]) ?>
    <?php endif; ?>
</span>
