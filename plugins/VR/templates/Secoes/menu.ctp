<?php
/**
 * Tela "Menu" do celular do perfil da empresa (Figma: Ce-vr-menu).
 *
 * @var \App\View\AppView $this
 */
?>
<?= $this->element('Financeiro.navegacao/lista_menu', ['itens' => [
    ['texto' => 'Faturas', 'icone' => 'invoice', 'url' => '/vr/faturas'],
    ['texto' => 'Relatórios', 'icone' => 'chart-bar', 'url' => '/vr/relatorios'],
    ['texto' => 'Configurações', 'icone' => 'gear', 'url' => '/vr/configuracoes'],
    ['texto' => 'Categorias', 'icone' => 'stack', 'url' => '/vr/categorias'],
]]) ?>
