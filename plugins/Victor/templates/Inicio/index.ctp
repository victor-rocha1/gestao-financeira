<?php
/**
 * Início do perfil Pessoal: o checklist das contas fixas e das assinaturas do mês (HU-31). O
 * resto do resumo do mês entra na etapa 9; o título e o menu vêm do layout `perfil`.
 * Enquanto a Abertura (HU-14) não tiver os passos 1 e 2, o Início leva até ela.
 *
 * @var \App\View\AppView $this
 * @var bool|null $abertura
 * @var array<string, mixed>|null $checklist ChecklistDoMes::ler()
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

if (empty($checklist) || ($checklist['contas'] === [] && $checklist['assinaturas'] === [])) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Nenhuma conta fixa ainda',
        'texto' => 'Cadastre as contas que você paga todo mês e as assinaturas para conferir aqui o que já foi pago.',
        'acao' => $this->element('botao', [
            'texto' => 'Cadastrar contas fixas',
            'icone' => 'plus',
            'url' => '/pessoal/contas-fixas/nova',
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
<?= $this->element('checklist', ['checklist' => $checklist]) ?>
