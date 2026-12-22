<?php
/**
 * Formulário de cartão de crédito (HU-15; na empresa, HU-33 F8): novo e edição. O Figma não tem
 * esta tela: segue o formulário de Contas bancárias. Na edição, embaixo: arquivar ou reativar.
 * As escolhas vêm do Financeiro\Service\OpcoesDoCartao.
 *
 * Uso: <?= $this->element('Financeiro.formulario_cartao', ['lista' => '/pessoal/cartoes']) ?>
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Cartao $cartao
 * @var array<string, string> $bancos
 * @var array<int, string> $dias
 * @var array<int, string> $contasPagamento Bancos e carteira ativos do perfil.
 * @var string $lista Endereço da lista de cartões do perfil (Cancelar, arquivar e reativar).
 */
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
$novo = $cartao->isNew();

$campos = $this->Form->create($cartao, [
    'url' => $this->request->getPath(),
    'class' => 'formulario',
    'novalidate' => true,
])
    . $this->Form->control('nome', [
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
    . ($contasPagamento === [] ? '<p class="formulario__ajuda">Cadastre antes o banco que paga a fatura.</p>' : '')
    . '<div class="formulario__acoes">'
    . $botao(['texto' => $novo ? 'Cadastrar cartão' : 'Salvar', 'tipo' => 'submit'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $lista])
    . '</div>'
    . $this->Form->end();
?>
<div class="contas-formulario">
    <?= $this->element('secao', ['id' => 'dados-do-cartao', 'titulo' => 'Dados do cartão', 'conteudo' => $campos, 'complemento' => null, 'descricao' => null]) ?>

    <?php if (!$novo) : ?>
        <?php
        $arquivado = $cartao->conta?->arquivada_em !== null;
        $guardar = '<div class="formulario"><p class="formulario__ajuda">'
            . ($arquivado
                ? 'Arquivado: fora das listas e do Lançar. Reative para ele voltar.'
                : 'Arquivar tira o cartão das listas e do Lançar e guarda as compras e as faturas.')
            . '</p>'
            . $this->Form->create(null, ['url' => "$lista/{$cartao->id}/" . ($arquivado ? 'reativar' : 'arquivar'), 'class' => 'formulario__acoes'])
            . $botao(['texto' => $arquivado ? 'Reativar cartão' : 'Arquivar cartão', 'variacao' => 'secundario', 'tipo' => 'submit'])
            . $this->Form->end()
            . '</div>';
        ?>
        <?= $this->element('secao', ['id' => 'arquivar', 'titulo' => 'Arquivar', 'conteudo' => $guardar, 'complemento' => null, 'descricao' => null]) ?>
    <?php endif; ?>
</div>
