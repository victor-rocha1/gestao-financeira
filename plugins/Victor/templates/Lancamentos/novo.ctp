<?php
/**
 * Lançar gasto (HU-09; Figma: Co-lanc-ar-despesa, Co-lanc-ar-despesa-restaurantes,
 * Co-lanc-ar-despesa-erro e Ce-lanc-ar-despesa).
 *
 * O formulário é o elemento formulario_gasto, o mesmo do Editar (HU-12). Com cartão
 * cadastrado, "Pagar com" troca entre conta e cartão (HU-16). Embaixo, o "Disponível depois de
 * salvar" (HU-35). Vindo do Início, abre na gaveta por cima dele (HU-35 D3); o Cancelar e o
 * Fechar voltam para o Início.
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
 * @var int|null $livre O dinheiro livre de agora (nulo se não deu para ler).
 * @var array<string, mixed>|null $fundo O Início, quando o Lançar abre por cima dele.
 */
$conteudo = $contas === []
    ? $this->element('estado_vazio', [
        'titulo' => 'Cadastre uma conta antes de lançar.',
        'texto' => 'O gasto sai de uma conta ou da carteira.',
        'acao' => $this->element('botao', ['texto' => 'Cadastrar conta', 'icone' => 'plus', 'url' => '/pessoal/contas-bancarias/nova']),
    ])
    : $this->element('Financeiro.formularios/formulario_gasto', [
        'previaDasFaturas' => '/pessoal/lancar/faturas',
        'acao' => '/pessoal/lancar',
        // Tirar, receber ou mudar dinheiro de conta não é despesa: cada um tem o seu formulário.
        'cabecalho' => $this->element('Financeiro.navegacao/abas', ['nome' => 'O que lançar', 'aba' => 'despesa', 'abas' => [
            'despesa' => ['Despesa', '/pessoal/lancar'],
            'entrada' => ['Entrada', '/pessoal/contas-bancarias/movimentar/entrada'],
            'retirada' => ['Retirada', '/pessoal/contas-bancarias/movimentar/retirada'],
            'transferir' => ['Transferir', '/pessoal/contas-bancarias/movimentar/transferir'],
        ]]),
        'ocultos' => ['chave_envio' => $chave, 'voltar' => $voltar],
        'botao' => 'Salvar despesa',
        'rodape' => $livre === null ? null : $this->element('Financeiro.formularios/livre_depois', ['rotulo' => 'Disponível depois de salvar', 'livre' => $livre, 'sinal' => -1]),
    ]);

if (empty($fundo)) {
    echo $conteudo;

    return;
}

echo $this->element('inicio/inicio', ['inicio' => $fundo]);
echo $this->element('gaveta', [
    'id' => 'lancar',
    'titulo' => 'Lançar despesa',
    'conteudo' => $conteudo,
    'fechar' => $voltar,
]);
