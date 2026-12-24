<?php
/**
 * Página de uma categoria (HU-08). O Figma não desenha esta tela: usa os blocos, campos e
 * botões que já existem. Renomear; na de gasto, o limite por mês (HU-27); na principal, as
 * subcategorias e a nova; embaixo, arquivar (ou reativar) e apagar, que só funciona sem
 * lançamento e sem subcategoria.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Categoria $categoria
 * @var array{icone: string|null, cor: string} $aparencia
 * @var bool $temLimite
 * @var array<int, int> $limites Categoria => limite do mês, em centavos.
 * @var bool $temSubcategorias
 * @var list<\Financeiro\Model\Entity\Categoria> $subcategorias
 * @var \Financeiro\Model\Entity\Orcamento $limite O formulário do limite: valor e a_partir_de.
 * @var array<string, string> $meses Os meses para o limite começar.
 * @var list<array{mes: \Cake\I18n\Date, limite: int|null}> $mudancas As já marcadas para depois.
 * @var string $enderecoDaLista Endereço da lista no perfil (TelaDeCategorias).
 */
use App\Apoio\Formatador;

$lista = $enderecoDaLista;
$endereco = "$lista/{$categoria->id}";
$botao = fn(array $dados): string => $this->element('botao', $dados + [
    'variacao' => 'principal',
    'icone' => null,
    'imagem' => null,
    'tipo' => 'button',
    'url' => null,
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);
$linha = fn(array $dados): string => $this->element('linha', $dados + [
    'descricao' => null,
    'icone' => null,
    'cor' => 'principal',
    'url' => null,
    'tipo' => null,
    'valor' => null,
    'atributos' => [],
]);
$bloco = fn(string $id, string $titulo, string $conteudo): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => null,
    'descricao' => null,
]);

$dados = '<div class="formulario">'
    . $linha([
        'titulo' => $categoria->nome,
        'descricao' => 'Ícone e cor iguais em todas as telas',
        'icone' => $aparencia['icone'] ?? ($categoria->grupo === 'gasto' ? 'tag' : null),
        'cor' => $aparencia['cor'],
    ])
    . $this->Form->create($categoria, ['url' => $endereco, 'class' => 'formulario', 'novalidate' => true])
    . $this->Form->control('nome', ['label' => 'Nome', 'maxlength' => 60, 'autocomplete' => 'off'])
    . '<div class="formulario__acoes">'
    . $botao(['texto' => 'Salvar', 'tipo' => 'submit'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $lista])
    . '</div>'
    . $this->Form->end()
    . '</div>';

$arquivada = $categoria->arquivada_em !== null;
$guardar = '<div class="formulario"><p class="formulario__ajuda">'
    . ($arquivada
        ? 'Arquivada: fora dos formulários. Reative para ela voltar.'
        : 'Arquivar tira a categoria dos formulários e guarda o histórico. Apagar só funciona se ela nunca foi usada.')
    . '</p><div class="formulario__acoes">'
    . $this->Form->create(null, ['url' => $endereco . ($arquivada ? '/reativar' : '/arquivar')])
    . $botao(['texto' => $arquivada ? 'Reativar categoria' : 'Arquivar categoria', 'variacao' => 'secundario', 'tipo' => 'submit'])
    . $this->Form->end()
    . $botao([
        'texto' => 'Apagar categoria',
        'variacao' => 'perigo',
        'atributos' => [
            'aria-haspopup' => 'dialog',
            'x-data' => 'modal',
            'data-modal' => 'confirmar-apagar-categoria',
            'x-on:click' => 'abrir',
        ],
    ])
    . '</div></div>';

// O foco abre no Cancelar: apagar não deve ser o caminho de um Enter distraído.
$confirmar = '<p class="modal__texto">A categoria ' . h($categoria->nome) . ' sai do sistema. Com lançamento ou subcategoria, ela não é apagada: arquive.</p>'
    . $this->Form->create(null, ['url' => $endereco . '/apagar', 'class' => 'modal__acoes'])
    . $botao([
        'texto' => 'Cancelar',
        'variacao' => 'secundario',
        'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus'],
    ])
    . $botao(['texto' => 'Apagar', 'variacao' => 'perigo', 'tipo' => 'submit'])
    . $this->Form->end();
?>
<div class="contas-formulario">
    <?= $bloco('dados-da-categoria', 'Dados da categoria', $dados) ?>

    <?php if ($temLimite) : ?>
        <?php
        $porMes = $this->Form->create($limite, ['url' => "$endereco/limite", 'class' => 'formulario', 'novalidate' => true])
            . '<div class="formulario__dupla">'
            . $this->Form->control('valor', [
                'type' => 'text',
                'label' => 'Teto (vazio: sem teto)',
                'inputmode' => 'decimal',
                'placeholder' => '0,00',
                'autocomplete' => 'off',
                'required' => false,
            ])
            . $this->Form->control('a_partir_de', ['type' => 'select', 'label' => 'Vale a partir de', 'options' => $meses, 'required' => false])
            . '</div>'
            . '<p class="formulario__ajuda">Segue valendo até você mudar. Os meses que já passaram não mudam.'
            . ($categoria->categoria_pai_id === null ? '' : ' Este teto conta só esta subcategoria.') . '</p>'
            . '<div class="formulario__acoes">' . $botao(['texto' => 'Salvar teto', 'variacao' => 'secundario', 'tipo' => 'submit']) . '</div>'
            . $this->Form->end();
        $marcadas = '';
        foreach ($mudancas as $mudanca) {
            $marcadas .= $linha([
                'titulo' => 'A partir de ' . mb_strtolower(Formatador::formatarMes($mudanca['mes']->year, $mudanca['mes']->month)),
                'valor' => $mudanca['limite'] === null ? 'Sem teto' : Formatador::formatarMoeda($mudanca['limite']),
            ]);
        }
        if ($marcadas !== '') {
            $porMes .= '<div class="categorias__mudancas">' . $marcadas . '</div>';
        }
        ?>
        <?= $bloco('limite', 'Teto por mês', $porMes) ?>
    <?php endif; ?>

    <?php if ($temSubcategorias) : ?>
        <?php
        $subs = '';
        foreach ($subcategorias as $sub) {
            $daSub = $limites[$sub->id] ?? null;
            $subs .= $linha([
                'titulo' => $sub->nome,
                'url' => "$lista/{$sub->id}",
                'valor' => $daSub === null ? null : 'Até ' . Formatador::formatarMoeda($daSub),
            ]);
        }
        if ($subs === '') {
            $subs = '<p class="contas__nada">Nenhuma subcategoria ainda.</p>';
        }
        $subs .= $this->Form->create(null, ['url' => "$endereco/subcategorias", 'class' => 'formulario categorias__nova'])
            . $this->Form->control('nome', [
                'id' => 'nova-subcategoria',
                'label' => 'Nova subcategoria',
                'maxlength' => 60,
                'autocomplete' => 'off',
                'required' => false,
            ])
            . '<div class="formulario__acoes">' . $botao(['texto' => 'Adicionar', 'variacao' => 'secundario', 'icone' => 'plus', 'tipo' => 'submit']) . '</div>'
            . $this->Form->end();
        ?>
        <?= $bloco('subcategorias', 'Subcategorias', $subs) ?>
    <?php endif; ?>

    <?= $bloco('arquivar-ou-apagar', 'Arquivar ou apagar', $guardar) ?>
    <?= $this->element('modal', ['id' => 'confirmar-apagar-categoria', 'titulo' => 'Apagar a categoria?', 'conteudo' => $confirmar, 'vidro' => false]) ?>
</div>
