<?php
/**
 * Formulário de cartão de crédito (HU-15; na empresa, HU-33 F8): novo e edição. O Figma não tem
 * esta tela: segue o formulário de Contas bancárias. Na edição, embaixo: arquivar ou reativar.
 * As escolhas vêm do Financeiro\Service\OpcoesDoCartao.
 *
 * Uso: <?= $this->element('Financeiro.formulario_cartao', ['lista' => '/pessoal/cartoes', 'comMeta' => true]) ?>
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Cartao $cartao
 * @var array<string, string> $bancos
 * @var array<int, string> $dias
 * @var array<int, string> $contasPagamento Bancos e carteira ativos do perfil.
 * @var string $lista Endereço da lista de cartões do perfil (Cancelar, arquivar e reativar).
 * @var bool $comMeta Mostra a meta da fatura, na tela o teto dela (só no perfil com Orçamento).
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
    . $this->element('Financeiro.campos_cartao', compact('bancos', 'dias', 'contasPagamento'))
    . (!$comMeta ? '' : $this->Form->control('meta', [
        'type' => 'text',
        'label' => 'Teto da fatura por mês (opcional)',
        'inputmode' => 'decimal',
        'placeholder' => '0,00',
        'autocomplete' => 'off',
        'required' => false,
    ]) . '<p class="formulario__ajuda">Até quanto você quer que a fatura chegue. Aparece no Orçamento.</p>')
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
