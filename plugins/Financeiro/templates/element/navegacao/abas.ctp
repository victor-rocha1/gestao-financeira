<?php
/**
 * Abas de um formulário com um endereço por aba: funcionam sem JavaScript. As mesmas em Lançar,
 * Movimentar conta e Aplicar ou resgatar.
 *
 * @var \App\View\AppView $this
 * @var string $nome O nome da navegação para o leitor de tela.
 * @var string $aba A chave da aba aberta.
 * @var array<string, array{0: string, 1: array<mixed>|string, 2?: string}> $abas Por chave: rótulo, endereço e, se não couber no celular, o nome curto.
 */
?>
<nav class="abas" aria-label="<?= h($nome) ?>">
    <?php foreach ($abas as $chave => $item) : ?>
        <a class="abas__aba" href="<?= $this->Url->build($item[1]) ?>" aria-label="<?= h($item[0]) ?>"<?= $chave === $aba ? ' aria-current="page"' : '' ?>>
            <span class="abas__rotulo"><?= h($item[0]) ?></span>
            <?php if (isset($item[2])) : ?>
                <span class="abas__curto" aria-hidden="true"><?= h($item[2]) ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>
