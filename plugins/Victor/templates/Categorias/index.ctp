<?php
/**
 * Categorias (HU-08; Figma: Co-categorias e Ce-categorias).
 *
 * Computador: gastos à esquerda (700) e entradas à direita (406). Celular: uma coluna, os
 * blocos de ponta a ponta. Limite por mês e objetivos não aparecem no MVP 1.
 * Ícone e cor vêm do ListaDeCategorias::aparencia(), o mesmo de toda tela.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $resumo ListaDeCategorias::resumo()
 * @var \Financeiro\Service\ListaDeCategorias $lista
 */
$endereco = fn(int $id): string => "/pessoal/categorias/$id";
// O element() junta as variáveis da tela com as passadas: cada chamada leva todas as chaves.
$linha = fn(array $dados): string => $this->element('linha', $dados + [
    'descricao' => null,
    'icone' => null,
    'cor' => 'principal',
    'url' => null,
    'tipo' => null,
    'valor' => null,
    'atributos' => [],
]);
$bloco = fn(string $id, string $titulo, string $conteudo, ?string $descricao = null): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => null,
    'descricao' => $descricao,
]);

$gastos = '';
foreach ($resumo['gastos'] as $item) {
    $aparencia = $lista->aparencia($item['categoria']);
    $nomes = array_map(fn($sub): string => $sub->nome, $item['subcategorias']);
    $gastos .= $linha([
        'titulo' => $item['categoria']->nome,
        'descricao' => $nomes === [] ? null : implode(', ', $nomes),
        'icone' => $aparencia['icone'] ?? 'tag',
        'cor' => $aparencia['cor'],
        'url' => $endereco($item['categoria']->id),
    ]);
}

$entradas = '';
foreach ($resumo['entradas'] as $categoria) {
    $entradas .= $linha(['titulo' => $categoria->nome, 'url' => $endereco($categoria->id)]);
}

$arquivadas = '';
foreach ($resumo['arquivadas'] as $categoria) {
    $arquivadas .= $linha([
        'titulo' => $categoria->nome,
        'descricao' => $categoria->categoria_pai_id === null ? 'Arquivada' : 'Subcategoria arquivada',
        'icone' => 'archive',
        'cor' => 'cinza',
        'url' => $endereco($categoria->id),
    ]);
}
?>
<?php if ($gastos === '' && $entradas === '') : ?>
    <?= $this->element('estado_vazio', [
        'titulo' => 'Nenhuma categoria ainda',
        'texto' => 'As categorias do perfil aparecem aqui.',
        'acao' => null,
    ]) ?>
<?php else : ?>
<div class="categorias">
    <div class="categorias__coluna">
        <?= $bloco('gastos', 'Gastos', $gastos !== '' ? $gastos : '<p class="contas__nada">Nenhuma categoria de gasto.</p>') ?>
    </div>
    <div class="categorias__coluna">
        <?= $bloco('entradas', 'Entradas', $entradas !== '' ? $entradas : '<p class="contas__nada">Nenhum tipo de entrada.</p>', 'Usadas em Movimentar conta, Entrada.') ?>
        <?php if ($arquivadas !== '') : ?>
            <?= $bloco('arquivadas', 'Arquivadas', $arquivadas) ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
