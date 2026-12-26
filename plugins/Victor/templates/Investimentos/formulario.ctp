<?php
/**
 * Formulário de investimento (HU-21): novo e edição. O Figma não tem esta tela: segue o
 * formulário de cartão e de Contas bancárias. No novo, o valor aplicado e a conta de onde saiu
 * (opcional: o dinheiro de antes de 2027 entra pela Abertura). Na edição, o saldo não aparece
 * para editar: muda pelos registros. A parte de outra pessoa (HU-25) só se escolhe antes do
 * primeiro registro: depois, aparece em texto. Embaixo: arquivar (sem saldo) ou reativar, e excluir.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Investimento $investimento
 * @var string|null $chave A chave do envio, no novo.
 * @var \Cake\I18n\Date $hoje
 * @var array<string, string> $bancos
 * @var array<string, string> $tipos
 * @var array<string, string> $resgates
 * @var array<int, string> $objetivos Categorias do grupo objetivo.
 * @var array<int, string> $pessoas Quem pode ter parte na aplicação.
 * @var bool $umaPessoa Só uma pessoa cadastrada: é a mãe.
 * @var bool $parteTravada A aplicação já tem registros: a parte não muda mais.
 * @var array<int, string> $contasOrigem Bancos e carteira ativos do perfil.
 */

$lista = '/pessoal/investimentos';
$novo = $investimento->isNew();

$campos = $this->Form->create($investimento, [
    'url' => $this->request->getPath(),
    'class' => 'formulario',
    'novalidate' => true,
])
    . ($chave !== null ? $this->Form->hidden('chave_envio', ['value' => $chave]) : '')
    . $this->element('campos/campos_investimento', compact('investimento', 'bancos', 'tipos', 'resgates', 'objetivos', 'pessoas', 'umaPessoa', 'parteTravada'));

if ($novo) {
    $campos .= $this->Form->control('valor', [
            'type' => 'text',
            'label' => 'Valor aplicado (opcional)',
            'inputmode' => 'decimal',
            'placeholder' => '0,00',
            'autocomplete' => 'off',
            'required' => false,
        ])
        . '<div class="formulario__dupla">'
        . $this->Form->control('conta_origem_id', [
            'type' => 'select',
            'label' => 'Saiu da conta',
            'options' => $contasOrigem,
            'empty' => 'Escolha a conta',
            'required' => false,
        ])
        . $this->element('Financeiro.campos/campo_data', ['hoje' => $hoje, 'rotulo' => 'Aplicado em'])
        . '</div>'
        . '<p class="formulario__ajuda">O dinheiro sai da conta escolhida e entra no investimento. Deixe o valor vazio se a aplicação é de antes de 2027: ela entra pela Abertura.</p>';
} else {
    $campos .= '<p class="formulario__ajuda">O saldo não se edita aqui: ele muda pelas aplicações, resgates e rendimentos.</p>';
}

$campos .= '<div class="formulario__acoes">'
    . $this->element('botao', ['texto' => $novo ? 'Cadastrar investimento' : 'Salvar', 'tipo' => 'submit'])
    . $this->element('botao', ['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $lista])
    . '</div>'
    . $this->Form->end();
?>
<div class="contas-formulario">
    <?= $this->element('secao', ['id' => 'dados-do-investimento', 'titulo' => 'Dados do investimento', 'conteudo' => $campos]) ?>

    <?php if (!$novo) : ?>
        <?php
        $endereco = "$lista/{$investimento->id}";
        $arquivado = $investimento->conta?->arquivada_em !== null;
        $guardar = '<div class="formulario"><p class="formulario__ajuda">'
            . ($arquivado
                ? 'Arquivado: fora das listas. Reative para ele voltar.'
                : 'Arquivar tira das listas o investimento sem saldo e guarda os registros dele.')
            . '</p>'
            . $this->Form->create(null, ['url' => "$endereco/" . ($arquivado ? 'reativar' : 'arquivar'), 'class' => 'formulario__acoes'])
            . $this->element('botao', ['texto' => $arquivado ? 'Reativar investimento' : 'Arquivar investimento', 'variacao' => 'secundario', 'tipo' => 'submit'])
            . $this->Form->end()
            . '</div>';

        $excluir = '<div class="formulario"><p class="formulario__ajuda">Excluir tira o investimento e os registros dele, e o dinheiro volta às contas de onde saiu.</p>'
            . '<div class="formulario__acoes">'
            . $this->element('botao', [
                'texto' => 'Excluir investimento',
                'variacao' => 'perigo',
                'icone' => 'trash',
                'atributos' => [
                    'aria-haspopup' => 'dialog',
                    'x-data' => 'modal',
                    'data-modal' => 'confirmar-excluir',
                    'x-on:click' => 'abrir',
                ],
            ])
            . '</div></div>';

        // O foco abre no Manter: excluir não deve ser o caminho de um Enter distraído.
        $confirmar = $this->element('aviso_fixo', [
            'tipo' => 'erro',
            'titulo' => 'Os registros deste investimento saem das contas',
            'texto' => 'As aplicações, os resgates e os rendimentos dele deixam de contar. Dá para desfazer logo depois.',
        ])
            . $this->Form->create(null, ['url' => "$endereco/excluir", 'class' => 'modal__acoes'])
            . $this->element('botao', [
                'texto' => 'Manter investimento',
                'variacao' => 'secundario',
                'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus'],
            ])
            . $this->element('botao', ['texto' => 'Excluir investimento', 'variacao' => 'perigo', 'tipo' => 'submit'])
            . $this->Form->end();
        ?>
        <?= $this->element('secao', ['id' => 'arquivar', 'titulo' => 'Arquivar', 'conteudo' => $guardar]) ?>
        <?= $this->element('secao', ['id' => 'excluir', 'titulo' => 'Excluir', 'conteudo' => $excluir]) ?>
        <?= $this->element('modal', [
            'id' => 'confirmar-excluir',
            'titulo' => 'Excluir este investimento?',
            'conteudo' => $confirmar,
            'vidro' => false,
        ]) ?>
    <?php endif; ?>
</div>
