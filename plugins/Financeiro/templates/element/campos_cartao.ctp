<?php
/**
 * Os campos do cartão de crédito, dentro de um formulário aberto com o cartão: no cadastro
 * (Financeiro.formulario_cartao) e no passo 3 da Abertura.
 *
 * @var \App\View\AppView $this
 * @var array<string, string> $bancos
 * @var array<int, string> $dias
 * @var array<int, string> $contasPagamento Bancos e carteira ativos do perfil.
 */
echo $this->Form->control('nome', [
        'label' => 'Nome',
        'maxlength' => 80,
        'placeholder' => 'Exemplo: Cartão Inter',
        'autocomplete' => 'off',
    ])
    . $this->Form->control('banco', [
        'type' => 'select',
        'label' => 'Banco',
        'options' => $bancos,
        'empty' => 'Outro banco',
    ])
    . $this->Form->control('limite', [
        'type' => 'text',
        'label' => 'Limite',
        'inputmode' => 'decimal',
        'placeholder' => '0,00',
        'autocomplete' => 'off',
    ])
    . '<div class="formulario__dupla">'
    . $this->Form->control('dia_fechamento', [
        'type' => 'select',
        'label' => 'Fecha todo dia',
        'options' => $dias,
        'empty' => 'Escolha',
    ])
    . $this->Form->control('dia_vencimento', [
        'type' => 'select',
        'label' => 'Vence todo dia',
        'options' => $dias,
        'empty' => 'Escolha',
    ])
    . '</div>'
    . '<p class="formulario__ajuda">Compra no dia do fechamento ou depois entra na fatura seguinte. Dia 31 vale como o último dia do mês.</p>'
    . $this->Form->control('conta_pagamento_id', [
        'type' => 'select',
        'label' => 'Debitado na conta',
        'options' => $contasPagamento,
        'empty' => 'Escolha a conta que paga a fatura',
    ])
    . ($contasPagamento === [] ? '<p class="formulario__ajuda">Cadastre antes o banco que paga a fatura.</p>' : '');
