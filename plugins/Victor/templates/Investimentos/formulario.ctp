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
use Cake\I18n\Date;
use Financeiro\Action\GravarLancamento;

$lista = '/pessoal/investimentos';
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
$secao = fn(string $id, string $titulo, string $conteudo): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => null,
    'descricao' => null,
]);
$novo = $investimento->isNew();

$campos = $this->Form->create($investimento, [
    'url' => $this->request->getPath(),
    'class' => 'formulario',
    'novalidate' => true,
])
    . ($chave !== null ? $this->Form->hidden('chave_envio', ['value' => $chave]) : '')
    . $this->Form->control('nome', [
        'label' => 'Nome',
        'maxlength' => 80,
        'placeholder' => 'Exemplo: Reserva no Inter',
        'autocomplete' => 'off',
    ])
    . '<div class="formulario__dupla">'
    . $this->Form->control('banco', [
        'type' => 'select',
        'label' => 'Banco',
        'options' => $bancos,
        'empty' => 'Outro banco',
    ])
    . $this->Form->control('tipo', [
        'type' => 'select',
        'label' => 'Tipo',
        'options' => $tipos,
        'empty' => 'Escolha',
    ])
    . '</div>'
    . $this->Form->control('objetivo_id', [
        'type' => 'select',
        'label' => 'Objetivo',
        'options' => $objetivos,
        'empty' => 'Sem objetivo',
    ])
    . '<div class="formulario__dupla">'
    . $this->Form->control('resgate', [
        'type' => 'select',
        'label' => 'Resgate',
        'options' => $resgates,
        'empty' => 'Escolha',
    ])
    . $this->Form->control('vence_em', [
        'type' => 'date',
        'label' => 'Vence em (opcional)',
        'required' => false,
    ])
    . '</div>'
    // HU-35: a sua parte entra como recurso no dinheiro livre, como na Abertura.
    . '<input type="hidden" name="entra_no_livre" value="0">'
    . '<label class="formulario__opcao"><input type="checkbox" name="entra_no_livre" value="1"' . ($investimento->conta?->entra_no_livre ? ' checked' : '') . '>'
    . '<span>Disponível para o dinheiro livre (posso resgatar se precisar)</span></label>';

if ($parteTravada && $investimento->parte_pessoa !== null) {
    $campos .= '<p class="formulario__ajuda">' . h($investimento->parte_pessoa . '% desta aplicação é '
        . ($umaPessoa ? 'da sua mãe' : 'de ' . $investimento->pessoa?->nome)
        . '. A parte não muda depois do primeiro registro. Se errou, exclua a aplicação e cadastre de novo.') . '</p>';
} elseif ($parteTravada && $pessoas !== []) {
    $campos .= '<p class="formulario__ajuda">Toda sua. A parte de outra pessoa só se marca antes do primeiro registro.</p>';
} elseif ($pessoas !== []) {
    $campos .= '<div class="formulario__dupla">'
        . $this->Form->control('pessoa_conta_id', [
            'type' => 'select',
            'label' => 'Parte de outra pessoa',
            'options' => $pessoas,
            'empty' => 'Ninguém',
            'required' => false,
        ])
        . $this->Form->control('parte_pessoa', [
            'type' => 'text',
            'label' => 'Parte dela (%)',
            'inputmode' => 'numeric',
            'maxlength' => 2,
            'placeholder' => 'Exemplo: 20',
            'autocomplete' => 'off',
            'required' => false,
        ])
        . '</div>'
        . '<p class="formulario__ajuda">A parte dela no saldo e no rendimento fica fora do seu patrimônio. Não muda depois do primeiro registro.</p>';
}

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
        . $this->Form->control('data', [
            'type' => 'date',
            'label' => 'Aplicado em',
            'max' => $hoje->format('Y-m-d'),
            'min' => (new Date(GravarLancamento::INICIO))->format('Y-m-d'),
            'required' => false,
        ])
        . '</div>'
        . '<p class="formulario__ajuda">O dinheiro sai da conta escolhida e entra no investimento. Deixe o valor vazio se a aplicação é de antes de 2027: ela entra pela Abertura.</p>';
} else {
    $campos .= '<p class="formulario__ajuda">O saldo não se edita aqui: ele muda pelas aplicações, resgates e rendimentos.</p>';
}

$campos .= '<div class="formulario__acoes">'
    . $botao(['texto' => $novo ? 'Cadastrar investimento' : 'Salvar', 'tipo' => 'submit'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $lista])
    . '</div>'
    . $this->Form->end();
?>
<div class="contas-formulario">
    <?= $secao('dados-do-investimento', 'Dados do investimento', $campos) ?>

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
            . $botao(['texto' => $arquivado ? 'Reativar investimento' : 'Arquivar investimento', 'variacao' => 'secundario', 'tipo' => 'submit'])
            . $this->Form->end()
            . '</div>';

        $excluir = '<div class="formulario"><p class="formulario__ajuda">Excluir tira o investimento e os registros dele, e o dinheiro volta às contas de onde saiu.</p>'
            . '<div class="formulario__acoes">'
            . $botao([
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
            . $botao([
                'texto' => 'Manter investimento',
                'variacao' => 'secundario',
                'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus'],
            ])
            . $botao(['texto' => 'Excluir investimento', 'variacao' => 'perigo', 'tipo' => 'submit'])
            . $this->Form->end();
        ?>
        <?= $secao('arquivar', 'Arquivar', $guardar) ?>
        <?= $secao('excluir', 'Excluir', $excluir) ?>
        <?= $this->element('modal', [
            'id' => 'confirmar-excluir',
            'titulo' => 'Excluir este investimento?',
            'conteudo' => $confirmar,
            'vidro' => false,
        ]) ?>
    <?php endif; ?>
</div>
