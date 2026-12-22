<?php
/**
 * Lançar gasto (HU-09; Figma: Co-lanc-ar-despesa, Co-lanc-ar-despesa-restaurantes,
 * Co-lanc-ar-despesa-erro e Ce-lanc-ar-despesa).
 *
 * O formulário é o elemento formulario_gasto, o mesmo do Editar (HU-12).
 * Com cartão cadastrado, "Pagar com" troca entre conta e cartão (HU-16). Ainda fora: "De quem
 * é" e "Livre depois de salvar" (etapa 9).
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\GastoForm $form
 * @var \Cake\I18n\Date $hoje
 * @var string $chave
 * @var string $voltar
 * @var list<\Financeiro\Model\Entity\Categoria> $atalhos
 * @var array<int, list<string>> $descricoes
 * @var \Financeiro\Service\ListaDeCategorias $categorias
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int}> $contas
 * @var list<\Financeiro\Model\Entity\Cartao> $cartoes
 */
if ($contas === []) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Cadastre uma conta antes de lançar.',
        'texto' => 'O gasto sai de uma conta ou da carteira.',
        'acao' => $this->element('botao', [
            'texto' => 'Cadastrar conta',
            'icone' => 'plus',
            'url' => '/pessoal/contas-bancarias/nova',
            'variacao' => 'principal',
            'imagem' => null,
            'tipo' => 'button',
            'desativado' => false,
            'carregando' => false,
            'atributos' => [],
        ]),
    ]);

    return;
}

echo $this->element('Financeiro.formulario_gasto', [
    'previaDasFaturas' => '/pessoal/lancar/faturas',
    'acao' => '/pessoal/lancar',
    'ocultos' => ['chave_envio' => $chave, 'voltar' => $voltar],
    'botao' => 'Salvar despesa',
]);
