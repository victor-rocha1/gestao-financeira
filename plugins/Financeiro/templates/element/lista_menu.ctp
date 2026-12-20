<?php
/**
 * Lista da tela "Menu" do celular (Figma: Ce-menu e Ce-vr-menu): as seções que não cabem
 * na barra, uma por linha (element `linha`), com o ícone numa bolinha colorida, o nome e a seta.
 *
 * @var \App\View\AppView $this
 * @var array<array{texto: string, icone: string, url: string, cor?: string}> $itens
 *   cor: principal (padrão), petroleo ou sucesso, como no Figma.
 */
?>
<nav class="lista-menu" aria-label="Mais seções">
    <?php foreach ($itens as $item) : ?>
        <?= $this->element('linha', [
            'titulo' => $item['texto'],
            'icone' => $item['icone'],
            'cor' => $item['cor'] ?? 'principal',
            'url' => $item['url'],
            // Todas as chaves: as variáveis da tela não podem mudar a linha.
            'descricao' => null,
            'tipo' => null,
            'valor' => null,
            'atributos' => [],
        ]) ?>
    <?php endforeach; ?>
</nav>
