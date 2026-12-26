<?php
/**
 * Lançar gasto da empresa (HU-33 F2; Figma: Co-vr-lanc-ar-gasto e Ce-vr-lanc-ar-gasto). O
 * formulário é o mesmo do Pessoal (elemento Financeiro.formulario_gasto), com as abas no topo.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\GastoForm $form
 * @var string $chave
 * @var string $voltar
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int}> $contas
 * @var int $livre O livre no caixa de agora (para o "depois de salvar").
 */
echo $this->element('Financeiro.formularios/formulario_gasto', [
    'previaDasFaturas' => '/vr/lancar/faturas',
    'acao' => '/vr/lancar',
    'ocultos' => ['chave_envio' => $chave, 'voltar' => $voltar],
    'botao' => 'Salvar gasto',
    'cabecalho' => $this->element('navegacao/abas_lancar', ['aba' => 'gasto']),
    'rodape' => $this->element('Financeiro.formularios/livre_depois', [
        'rotulo' => 'Livre na ' . \Cake\Core\Configure::read('identidade.empresa.nome') . ' depois de salvar',
        'livre' => $livre,
        'sinal' => -1,
    ]),
]);
