<?php
/**
 * Categorias (HU-08; Figma: Co-categorias e Ce-categorias; na empresa, HU-33 F8), igual nos
 * dois perfis.
 *
 * Computador: gastos à esquerda (700) e entradas à direita (406). Celular: uma coluna, os
 * blocos de ponta a ponta. À direita de cada gasto, o limite do mês (HU-27). Os objetivos não
 * aparecem aqui.
 * Ícone e cor vêm do ListaDeCategorias::aparencia(), o mesmo de toda tela.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $resumo ListaDeCategorias::resumo()
 * @var \Financeiro\Service\ListaDeCategorias $lista
 * @var array<int, int> $limites Categoria => limite do mês, em centavos.
 * @var string $enderecoDaLista Endereço desta lista no perfil (TelaDeCategorias).
 * @var string $tituloDosGastos Nome do bloco de gastos.
 * @var bool $comLimite Mostra o limite do mês à direita de cada gasto.
 */
use App\Apoio\Formatador;

$endereco = fn(int $id): string => "$enderecoDaLista/$id";
// O element() junta as variáveis da tela com as passadas: cada chamada leva todas as chaves.
$linha = fn(array $dados): string => $this->element('linha', $dados + [
    'descricao' => null,
    'icone' => null,
    'cor' => 'principal',
    'url' => null,
    'tipo' => null,
    'valor' => null,
    'complemento' => null,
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
    $limite = $comLimite ? ($limites[$item['categoria']->id] ?? null) : null;
    // A subcategoria com limite próprio leva o valor ao lado do nome.
    $nomes = array_map(
        fn($sub): string => $sub->nome . ($comLimite && isset($limites[$sub->id]) ? ' (até ' . Formatador::formatarMoeda($limites[$sub->id]) . ')' : ''),
        $item['subcategorias'],
    );
    $gastos .= $linha([
        'titulo' => $item['categoria']->nome,
        'descricao' => $nomes === [] ? null : implode(', ', $nomes),
        'icone' => $aparencia['icone'] ?? 'tag',
        'cor' => $aparencia['cor'],
        'url' => $endereco($item['categoria']->id),
        'valor' => $limite === null ? null : Formatador::formatarMoeda($limite),
        'complemento' => $comLimite && $limite === null ? 'Sem teto' : null,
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
        <?= $bloco('gastos', $tituloDosGastos, $gastos !== '' ? $gastos : '<p class="contas__nada">Nenhuma categoria de gasto.</p>') ?>
    </div>
    <div class="categorias__coluna">
        <?= $bloco('entradas', 'Entradas', $entradas !== '' ? $entradas : '<p class="contas__nada">Nenhum tipo de entrada.</p>', 'Usadas em Movimentar conta, Entrada.') ?>
        <?php if ($arquivadas !== '') : ?>
            <?= $bloco('arquivadas', 'Arquivadas', $arquivadas) ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
