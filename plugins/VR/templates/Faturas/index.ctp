<?php
/**
 * Faturas da empresa (HU-33 F8; Figma: Co-vr-faturas e Ce-vr-faturas): sem cartão, o estado
 * vazio com o cadastro; com cartão, um por linha.
 *
 * @var \App\View\AppView $this
 * @var string $empresa Nome da empresa (config/identidade.php).
 * @var list<\Financeiro\Model\Entity\Cartao> $cartoes Ativos.
 */
$cadastrar = $this->element('botao', [
    'texto' => 'Cadastrar cartão',
    'icone' => 'plus',
    'variacao' => 'secundario',
    'url' => '/vr/faturas/novo',
    'imagem' => null,
    'tipo' => 'button',
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);
?>
<?php if ($cartoes === []) : ?>
    <?= $this->element('estado_vazio', [
        'titulo' => 'A ' . $empresa . ' ainda não tem cartão',
        'texto' => 'Quando você definir o cartão, as compras e o total de cada fatura aparecem aqui.',
        'acao' => $cadastrar,
    ]) ?>
<?php else : ?>
    <?php
    $linhas = '';
    foreach ($cartoes as $cartao) {
        $linhas .= $this->element('linha', [
            'titulo' => (string)$cartao->conta?->nome,
            'descricao' => sprintf('Fecha todo dia %d e vence todo dia %d', $cartao->dia_fechamento, $cartao->dia_vencimento),
            'icone' => 'credit-card',
            'cor' => 'principal',
            'valor' => null,
            'complemento' => null,
            'url' => null,
            'tipo' => null,
            'atributos' => [],
        ]);
    }
    ?>
    <?= $this->element('secao', ['id' => 'cartoes', 'titulo' => 'Cartões', 'conteudo' => $linhas, 'complemento' => $cadastrar, 'descricao' => null]) ?>
<?php endif; ?>
