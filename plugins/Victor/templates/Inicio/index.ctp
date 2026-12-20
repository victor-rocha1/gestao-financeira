<?php
/**
 * Início do perfil Pessoal. O resumo do mês entra na etapa 9; o título e o menu vêm do layout `perfil`.
 * Enquanto a Abertura (HU-14) não tiver os passos 1 e 2, o Início leva até ela.
 *
 * @var \App\View\AppView $this
 * @var bool|null $abertura
 */
if (!empty($abertura)) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Comece pela Abertura',
        'texto' => 'Informe quanto tinha em cada conta em 31 de dezembro de 2026, para janeiro começar com o saldo certo.',
        'acao' => $this->element('botao', [
            'texto' => 'Fazer a Abertura',
            'icone' => 'flag',
            'url' => '/pessoal/abertura',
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
?>
<?= $this->element('estado_vazio', [
    'titulo' => 'Nada lançado ainda',
    'texto' => 'O resumo do mês aparece aqui depois do primeiro lançamento.',
]) ?>
