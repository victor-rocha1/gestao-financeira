<?php
/**
 * Tela "Menu" do celular do perfil Pessoal (Figma: Ce-menu).
 *
 * @var \App\View\AppView $this
 */
?>
<?= $this->element('Financeiro.navegacao/lista_menu', ['itens' => [
    ['texto' => 'Contas a pagar', 'icone' => 'receipt', 'url' => '/pessoal/contas-a-pagar'],
    ['texto' => 'Contas bancárias', 'icone' => 'bank', 'url' => '/pessoal/contas-bancarias', 'cor' => 'petroleo'],
    ['texto' => 'Investimentos', 'icone' => 'trend-up', 'url' => '/pessoal/investimentos', 'cor' => 'sucesso'],
    ['texto' => 'Orçamento', 'icone' => 'target', 'url' => '/pessoal/orcamento'],
    ['texto' => 'Relatórios', 'icone' => 'chart-bar', 'url' => '/pessoal/relatorios'],
    ['texto' => 'Configurações', 'icone' => 'gear', 'url' => '/pessoal/configuracoes'],
    ['texto' => 'Categorias', 'icone' => 'stack', 'url' => '/pessoal/categorias'],
]]) ?>
