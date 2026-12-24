<?php
/**
 * Os campos do investimento (HU-21 e HU-25), dentro de um formulário aberto com ele: no cadastro
 * e no passo 5 da Abertura. O dinheiro (aplicação ou saldo de 2026) fica com cada tela.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Investimento $investimento
 * @var array<string, string> $bancos
 * @var array<string, string> $tipos
 * @var array<string, string> $resgates
 * @var array<int, string> $objetivos
 * @var array<int, string> $pessoas
 * @var bool $umaPessoa
 * @var bool $parteTravada A aplicação já tem registros: a parte não muda mais.
 */
$campos = $this->Form->control('nome', [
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

echo $campos;
