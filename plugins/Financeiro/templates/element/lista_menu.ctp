<?php
/**
 * Lista da tela "Menu" do celular (Figma: Ce-menu e Ce-vr-menu): as seções que não cabem
 * na barra, uma por linha, com o ícone numa bolinha colorida, o nome e a seta.
 *
 * @var \App\View\AppView $this
 * @var array<array{texto: string, icone: string, url: string, cor?: string}> $itens
 *   cor: principal (padrão), petroleo ou sucesso, como no Figma.
 */
?>
<nav class="lista-menu" aria-label="Mais seções">
    <?php foreach ($itens as $item) :
        $cor = $item['cor'] ?? 'principal';
        if (!in_array($cor, ['principal', 'petroleo', 'sucesso'], true)) {
            throw new InvalidArgumentException("Cor de item do menu desconhecida: $cor");
        }
        ?>
        <a class="lista-menu__linha" href="<?= h($this->Url->build($item['url'])) ?>">
            <span class="lista-menu__icone lista-menu__icone--<?= $cor ?>"><?= $this->element('icone', ['nome' => $item['icone'], 'preenchido' => true]) ?></span>
            <span class="lista-menu__texto"><?= h($item['texto']) ?></span>
            <?= $this->element('icone', ['nome' => 'caret-right']) ?>
        </a>
    <?php endforeach; ?>
</nav>
