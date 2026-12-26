<?php
/**
 * Linha com ícone e seta (Figma: Configurações e Menu do celular): o ícone numa bolinha
 * colorida, o título, a descrição e a seta.
 *
 * Com `url`, é um link; com `tipo`, um botão (dentro de um formulário ou abrindo um modal);
 * sem nenhum dos dois, só texto, sem seta. Com `valor`, o valor fica à direita, no lugar da seta
 * (Figma: Reservas em Contas bancárias).
 *
 * @var \App\View\AppView $this
 * @var string $titulo
 * @var string|null $descricao
 * @var string|null $icone Nome do ícone Phosphor. Vazio: só o texto (Figma: Entradas em Categorias)
 * @var string $cor principal (padrão), sucesso, uma das 7 cores de categoria (azul, verde, roxo,
 *   rosa, laranja, petroleo, cinza), investimento ou a de um banco (inter, bradesco)
 * @var string|null $valor Texto à direita (já formatado, como "R$ 900,00")
 * @var string|null $complemento Linha menor embaixo do valor (Figma: "+ R$ 694,00" em Investimentos).
 *   Sem valor, fica sozinha à direita (Figma: "Sem limite" em Categorias)
 * @var array|string|null $url
 * @var string|null $tipo submit ou button
 * @var array<string, string> $atributos Extras, como os do Alpine. Não trocam classe, tipo nem endereço.
 */
$cor ??= 'principal';
$cores = ['principal', 'sucesso', 'erro', 'azul', 'verde', 'roxo', 'rosa', 'laranja', 'petroleo', 'cinza', 'investimento', 'inter', 'bradesco'];
if (!in_array($cor, $cores, true)) {
    throw new InvalidArgumentException("Cor de linha desconhecida: $cor");
}
$tipo ??= null;
if ($tipo !== null && !in_array($tipo, ['submit', 'button'], true)) {
    throw new InvalidArgumentException("Tipo de linha desconhecido: $tipo");
}
$extras = $this->Html->templater()->formatAttributes($atributos ?? [], ['class', 'type', 'href']);

ob_start();
?>
    <?php if (!empty($icone)) : ?>
    <span class="linha__icone linha__icone--<?= $cor ?>"><?= $this->element('icone', ['nome' => $icone, 'preenchido' => true]) ?></span>
    <?php endif; ?>
    <span class="linha__texto">
        <span class="linha__titulo"><?= h($titulo) ?></span>
        <?php if (!empty($descricao)) : ?>
            <span class="linha__descricao"><?= h($descricao) ?></span>
        <?php endif; ?>
    </span>
<?php
$conteudo = (string)ob_get_clean();
$seta = $this->element('icone', ['nome' => 'caret-right']);
$temValor = isset($valor) && $valor !== '';
if ($temValor) {
    $seta = '<span class="linha__valor">' . h($valor) . '</span>';
    if (!empty($complemento)) {
        $seta = '<span class="linha__valores">' . $seta . ' <span class="linha__complemento">' . h($complemento) . '</span></span>';
    }
} elseif (!empty($complemento)) {
    $temValor = true;
    $seta = '<span class="linha__complemento">' . h($complemento) . '</span>';
}
?>
<?php if (!empty($url)) : ?>
<a class="linha" href="<?= $this->Url->build($url) ?>"<?= $extras ?>><?= $conteudo ?><?= $seta ?></a>
<?php elseif ($tipo !== null) : ?>
<button type="<?= $tipo ?>" class="linha"<?= $extras ?>><?= $conteudo ?><?= $seta ?></button>
<?php else : ?>
<div class="linha"<?= $extras ?>><?= $conteudo ?><?= $temValor ? $seta : '' ?></div>
<?php endif; ?>
