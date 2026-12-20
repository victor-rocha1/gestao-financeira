<?php
/**
 * Formulário de conta (HU-07): nova e edição. Banco, carteira ou pessoa; o tipo não muda depois
 * de criado. Com JavaScript, só aparece o campo do tipo escolhido (banco ou onde o dinheiro da
 * pessoa fica); sem ele, aparecem todos e a Action ignora o que não é do tipo.
 *
 * Na edição, embaixo: arquivar (ou reativar) e apagar, que só funciona sem movimentação.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Conta $conta
 * @var array<string, string> $tipos
 * @var array<string, string> $bancos
 * @var array<int, string> $guardaDinheiro Bancos e carteira ativos do perfil.
 */
$lista = '/pessoal/contas-bancarias';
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
$nova = $conta->isNew();

$campos = $this->Form->create($conta, [
    'url' => $this->request->getPath(),
    'class' => 'formulario',
    'x-data' => 'formularioConta',
    'novalidate' => true,
])
    . $this->Form->control('nome', [
        'label' => 'Nome',
        'maxlength' => 80,
        'placeholder' => 'Exemplo: Conta Inter',
        'autocomplete' => 'off',
    ])
    . $this->Form->control('tipo', [
        'type' => 'select',
        'label' => 'Tipo',
        'options' => $tipos,
        'disabled' => !$nova,
        'x-on:change' => 'trocarTipo',
    ])
    . ($nova ? '' : '<p class="formulario__ajuda">O tipo não muda depois de criado.</p>')
    . '<div class="formulario__grupo" x-show="ehBanco">'
    . $this->Form->control('banco', [
        'type' => 'select',
        'label' => 'Banco',
        'options' => $bancos,
        'empty' => 'Outro banco',
    ])
    . '</div>'
    . '<div class="formulario__grupo" x-show="ehPessoa">'
    . $this->Form->control('guardado_em_conta_id', [
        'type' => 'select',
        'label' => 'Onde o dinheiro dela fica',
        'options' => $guardaDinheiro,
        'empty' => 'Escolha o banco ou a carteira',
    ])
    . ($guardaDinheiro === [] ? '<p class="formulario__ajuda">Cadastre antes o banco ou a carteira onde o dinheiro fica.</p>' : '')
    . '</div>'
    . '<div class="formulario__acoes">'
    . $botao(['texto' => $nova ? 'Cadastrar conta' : 'Salvar', 'tipo' => 'submit'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $lista])
    . '</div>'
    . $this->Form->end();
?>
<div class="contas-formulario">
    <?= $this->element('secao', ['id' => 'dados-da-conta', 'titulo' => 'Dados da conta', 'conteudo' => $campos, 'complemento' => null, 'descricao' => null]) ?>

    <?php if (!$nova) : ?>
        <?php
        $endereco = "$lista/{$conta->id}";
        $arquivada = $conta->arquivada_em !== null;
        $guardar = '<div class="formulario"><p class="formulario__ajuda">'
            . ($arquivada
                ? 'Arquivada: fora das listas e dos totais. Reative para ela voltar.'
                : 'Arquivar tira a conta das listas e dos totais e guarda a história. Apagar só funciona se ela nunca foi usada.')
            . '</p>'
            . '<div class="formulario__acoes">'
            . $this->Form->create(null, ['url' => $endereco . ($arquivada ? '/reativar' : '/arquivar')])
            . $botao(['texto' => $arquivada ? 'Reativar conta' : 'Arquivar conta', 'variacao' => 'secundario', 'tipo' => 'submit'])
            . $this->Form->end()
            . $botao([
                'texto' => 'Apagar conta',
                'variacao' => 'perigo',
                'atributos' => [
                    'aria-haspopup' => 'dialog',
                    'x-data' => 'modal',
                    'data-modal' => 'confirmar-apagar-conta',
                    'x-on:click' => 'abrir',
                ],
            ])
            . '</div></div>';

        // O foco abre no Cancelar: apagar não deve ser o caminho de um Enter distraído.
        $confirmar = '<p class="modal__texto">A conta ' . h($conta->nome) . ' sai do sistema. Com movimentação, ela não é apagada: arquive.</p>'
            . $this->Form->create(null, ['url' => $endereco . '/apagar', 'class' => 'modal__acoes'])
            . $botao([
                'texto' => 'Cancelar',
                'variacao' => 'secundario',
                'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus'],
            ])
            . $botao(['texto' => 'Apagar', 'variacao' => 'perigo', 'tipo' => 'submit'])
            . $this->Form->end();
        ?>
        <?= $this->element('secao', ['id' => 'arquivar-ou-apagar', 'titulo' => 'Arquivar ou apagar', 'conteudo' => $guardar, 'complemento' => null, 'descricao' => null]) ?>
        <?= $this->element('modal', ['id' => 'confirmar-apagar-conta', 'titulo' => 'Apagar a conta?', 'conteudo' => $confirmar, 'vidro' => false]) ?>
    <?php endif; ?>
</div>
