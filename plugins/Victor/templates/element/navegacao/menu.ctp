<?php
/**
 * Itens do menu do perfil Pessoal (Figma: Co-dashboard e Ce-dashboard). O desenho é do
 * Financeiro.menu; aqui ficam só as listas.
 *
 * @var \App\View\AppView $this
 * @var string $secao Seção aberta
 * @var string $trocarPerfil Destino no outro perfil (o layout `perfil` calcula)
 * @var string $escolherPerfil Id do popup "Qual perfil abrir?"
 */
use Cake\Core\Configure;

echo $this->element('Financeiro.navegacao/menu', [
    'perfil' => ['nome' => Configure::read('identidade.pessoal.nome'), 'imagem' => Configure::read('identidade.pessoal.foto')],
    'trocarPerfil' => $trocarPerfil,
    'escolherPerfil' => $escolherPerfil,
    'lateral' => [
        ['texto' => 'Início', 'icone' => 'house', 'url' => '/pessoal', 'secao' => 'inicio'],
        ['texto' => 'Movimentações', 'icone' => 'list-bullets', 'url' => '/pessoal/movimentacoes', 'secao' => 'movimentacoes'],
        ['texto' => 'Cartões', 'icone' => 'credit-card', 'url' => '/pessoal/cartoes', 'secao' => 'cartoes'],
        ['texto' => 'Contas a pagar', 'icone' => 'receipt', 'url' => '/pessoal/contas-a-pagar', 'secao' => 'contas-a-pagar'],
        ['texto' => 'Contas bancárias', 'icone' => 'bank', 'url' => '/pessoal/contas-bancarias', 'secao' => 'contas-bancarias'],
        ['texto' => 'Investimentos', 'icone' => 'trend-up', 'url' => '/pessoal/investimentos', 'secao' => 'investimentos'],
        ['texto' => 'Orçamento', 'icone' => 'target', 'url' => '/pessoal/orcamento', 'secao' => 'orcamento'],
        ['texto' => 'Relatórios', 'icone' => 'chart-bar', 'url' => '/pessoal/relatorios', 'secao' => 'relatorios'],
        ['texto' => 'Configurações', 'icone' => 'gear', 'url' => '/pessoal/configuracoes', 'secao' => 'configuracoes'],
    ],
    'barra' => [
        ['texto' => 'Início', 'icone' => 'house', 'url' => '/pessoal', 'secao' => 'inicio'],
        ['texto' => 'Movimentos', 'icone' => 'list-bullets', 'url' => '/pessoal/movimentacoes', 'secao' => 'movimentacoes'],
        ['texto' => 'Cartões', 'icone' => 'credit-card', 'url' => '/pessoal/cartoes', 'secao' => 'cartoes'],
    ],
    'menu' => '/pessoal/menu',
    'lancar' => '/pessoal/lancar',
    'secao' => $secao ?? '',
]);
