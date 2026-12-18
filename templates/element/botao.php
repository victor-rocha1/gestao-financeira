<?php
/**
 * Botão do Figma (Componentes > Botões).
 *
 * Uso: <?= $this->element('botao', ['texto' => 'Salvar', 'tipo' => 'submit']) ?>
 *
 * @var \App\View\AppView $this
 * @var string $texto
 * @var string $variacao principal (padrão), secundario, perigo, discreto ou pequeno
 * @var string|null $icone Nome do ícone Phosphor, antes do texto
 * @var string|null $imagem Imagem de 20 px antes do texto, a partir do webroot (ex.: img/google.svg)
 * @var string $tipo button (padrão) ou submit
 * @var array|string|null $url Com url, vira link
 * @var bool $desativado
 * @var bool $carregando Desativa e mostra o ícone girando
 * @var array<string, string> $atributos Extras, como os do Alpine (x-data, x-on:click, data-modal).
 *   Não trocam classe, tipo, endereço nem o desativado.
 */
$variacao ??= 'principal';
$tipo ??= 'button';
if (!in_array($variacao, ['principal', 'secundario', 'perigo', 'discreto', 'pequeno'], true)) {
    throw new InvalidArgumentException("Variação de botão desconhecida: $variacao");
}
if (!in_array($tipo, ['button', 'submit'], true)) {
    throw new InvalidArgumentException("Tipo de botão desconhecido: $tipo");
}
$carregando = !empty($carregando);
$desativado = !empty($desativado) || $carregando;

$conteudo = '';
if ($carregando) {
    $conteudo .= '<span class="botao__carregando">' . $this->element('icone', ['nome' => 'circle-notch']) . '</span>';
} elseif (!empty($icone)) {
    $conteudo .= $this->element('icone', ['nome' => $icone]);
} elseif (!empty($imagem)) {
    $conteudo .= '<img src="' . h($this->Url->webroot($imagem)) . '" alt="" width="20" height="20">';
}
$conteudo .= '<span>' . h($texto) . '</span>';
$classe = "botao botao--$variacao";
$extras = $this->Html->templater()->formatAttributes(
    $atributos ?? [],
    ['class', 'type', 'href', 'disabled', 'aria-disabled', 'aria-busy', 'tabindex'],
);
?>
<?php if (!empty($url)) : ?>
<a class="<?= $classe ?>"<?= $extras ?><?= $desativado ? ' aria-disabled="true" tabindex="-1"' : ' href="' . h($this->Url->build($url)) . '"' ?>><?= $conteudo ?></a>
<?php else : ?>
<button type="<?= $tipo ?>" class="<?= $classe ?>"<?= $extras ?><?= $desativado ? ' disabled' : '' ?><?= $carregando ? ' aria-busy="true"' : '' ?>><?= $conteudo ?></button>
<?php endif; ?>
