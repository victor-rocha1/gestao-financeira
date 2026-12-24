<?php
/**
 * Os campos da conta (HU-07), dentro de um formulário aberto com ela: em Contas bancárias e nos
 * passos 1 e 2 da Abertura. Cada tipo diz o que é. Com JavaScript, só aparece o campo do tipo
 * escolhido (o banco, ou onde o dinheiro da pessoa fica); sem ele, aparecem todos e a Action
 * ignora o que não é do tipo. Depois de criada, ou com um tipo só, o tipo não se escolhe.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Conta $conta
 * @var array<string, array{rotulo: string, ajuda: string}> $tipos Vazio: o tipo da conta já veio pronto.
 * @var array<string, string> $bancos
 * @var array<int, string> $guardaDinheiro Bancos e carteira ativos do perfil.
 */
use Financeiro\Enum\TipoConta;

$fixo = $conta->isNew() && $tipos !== [] ? null : TipoConta::tryFrom((string)$conta->get('tipo'));
$pessoa = $fixo === TipoConta::Pessoa;
$mostra = fn(TipoConta $tipo): bool => $fixo === $tipo || ($fixo === null && isset($tipos[$tipo->value]));
$quando = fn(string $regra): string => $fixo === null ? ' x-show="' . $regra . '"' : '';
?>
<div class="formulario" x-data="formularioConta">
    <?php if ($fixo === null) : ?>
        <?= $this->element('escolha', ['nome' => 'tipo', 'rotulo' => 'Tipo', 'opcoes' => $tipos, 'aoTrocar' => 'trocarTipo']) ?>
    <?php elseif (!$conta->isNew()) : ?>
        <p class="formulario__ajuda">Tipo: <strong><?= h($fixo->rotulo()) ?></strong>. O tipo não muda depois de criado.</p>
    <?php endif; ?>
    <?= $this->Form->control('nome', [
        'label' => $pessoa ? 'Nome da pessoa' : 'Nome',
        'maxlength' => 80,
        'placeholder' => $pessoa ? 'Exemplo: Mãe' : 'Exemplo: Conta Inter',
        'autocomplete' => 'off',
    ]) ?>
    <?php if ($mostra(TipoConta::Banco)) : ?>
    <div class="formulario__grupo"<?= $quando('ehBanco') ?>>
        <?= $this->Form->control('banco', ['type' => 'select', 'label' => 'Banco', 'options' => $bancos, 'empty' => 'Outro banco']) ?>
    </div>
    <?php endif; ?>
    <?php if ($mostra(TipoConta::Pessoa)) : ?>
    <div class="formulario__grupo"<?= $quando('ehPessoa') ?>>
        <?= $this->Form->control('guardado_em_conta_id', [
            'type' => 'select',
            'label' => 'Onde o dinheiro dela fica',
            'options' => $guardaDinheiro,
            'empty' => 'Escolha o banco ou a carteira',
        ]) ?>
        <?php if ($guardaDinheiro === []) : ?>
            <p class="formulario__ajuda">Cadastre antes o banco ou a carteira onde o dinheiro fica.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
