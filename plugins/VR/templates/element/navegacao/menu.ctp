<?php
/**
 * Itens do menu do perfil da empresa (Figma: Co-vr-ini-cio e Ce-vr-ini-cio). O desenho é do
 * Financeiro.menu; aqui ficam só as listas.
 *
 * @var \App\View\AppView $this
 * @var string $secao Seção aberta
 * @var string $trocarPerfil Destino no outro perfil (o layout `perfil` calcula)
 * @var string $escolherPerfil Id do popup "Qual perfil abrir?"
 */
use Cake\Core\Configure;

// Antes do saldo inicial (HU-33 F1), só a bolinha de trocar de perfil: sem itens e sem Lançar.
$semMenu = (bool)$this->get('semMenu');

echo $this->element('Financeiro.navegacao/menu', [
    'perfil' => ['nome' => Configure::read('identidade.empresa.nome'), 'imagem' => Configure::read('identidade.empresa.logo')],
    'trocarPerfil' => $trocarPerfil,
    'escolherPerfil' => $escolherPerfil,
    'lateral' => $semMenu ? [] : [
        ['texto' => 'Início', 'icone' => 'house', 'url' => '/vr', 'secao' => 'inicio'],
        ['texto' => 'Movimentações', 'icone' => 'list-bullets', 'url' => '/vr/movimentacoes', 'secao' => 'movimentacoes'],
        ['texto' => 'Pagamentos', 'icone' => 'hand-coins', 'url' => '/vr/pagamentos', 'secao' => 'pagamentos'],
        ['texto' => 'Faturas', 'icone' => 'invoice', 'url' => '/vr/faturas', 'secao' => 'faturas'],
        ['texto' => 'Relatórios', 'icone' => 'chart-bar', 'url' => '/vr/relatorios', 'secao' => 'relatorios'],
        // Configurações também na empresa, para sair de qualquer perfil (HU-05).
        ['texto' => 'Configurações', 'icone' => 'gear', 'url' => '/vr/configuracoes', 'secao' => 'configuracoes'],
    ],
    'barra' => $semMenu ? [] : [
        ['texto' => 'Início', 'icone' => 'house', 'url' => '/vr', 'secao' => 'inicio'],
        ['texto' => 'Movimentos', 'icone' => 'list-bullets', 'url' => '/vr/movimentacoes', 'secao' => 'movimentacoes'],
        ['texto' => 'Pagamentos', 'icone' => 'hand-coins', 'url' => '/vr/pagamentos', 'secao' => 'pagamentos'],
    ],
    'menu' => '/vr/menu',
    'lancar' => $semMenu ? null : '/vr/lancar',
    'secao' => $secao ?? '',
]);
