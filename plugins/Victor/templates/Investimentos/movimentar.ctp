<?php
/**
 * Aplicar e resgatar (HU-24). Sem tela no Figma: segue o Movimentar conta (HU-10).
 *
 * Uma aba por endereço (links: funcionam sem JavaScript). O quadro "Como fica" mostra antes e
 * depois; quem calcula é o Alpine `movimentarConta`, com os saldos em `data-contas` e
 * `data-aplicacoes`.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\AplicacaoForm $form
 * @var string $aba
 * @var int|null $escolhida A aplicação de onde veio: as abas e o Cancelar voltam a ela.
 * @var \Cake\I18n\Date $hoje
 * @var string $chave
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int}> $contas
 * @var list<array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int}> $aplicacoes As que servem nesta aba.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\GravarLancamento;
use Financeiro\Form\AplicacaoForm;

$lista = '/pessoal/investimentos';
$resgatar = $aba === AplicacaoForm::RESGATAR;
$consulta = $escolhida === null ? '' : "?investimento=$escolhida";

$saldos = [];
$opcoesDeConta = [];
foreach ($contas as $item) {
    $saldos[$item['conta']->id] = ['nome' => $item['conta']->nome, 'saldo' => $item['saldo']];
    $opcoesDeConta[$item['conta']->id] = $item['conta']->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
}
$investidos = [];
$opcoesDeAplicacao = [];
foreach ($aplicacoes as $item) {
    $nome = (string)$item['investimento']->conta?->nome;
    $investidos[$item['investimento']->id] = ['nome' => $nome, 'saldo' => $item['saldo']];
    $opcoesDeAplicacao[$item['investimento']->id] = $nome . ', ' . Formatador::formatarMoeda($item['saldo']);
}
$escolha = fn(string $campo, string $rotulo, array $opcoes, string $vazio): string => $this->Form->control($campo, [
    'type' => 'select',
    'label' => $rotulo,
    'options' => $opcoes,
    // Só uma opção já vem escolhida, menos quando a pedida ficou de fora (sem saldo, no resgate).
    'empty' => count($opcoes) > 1 || ($campo === 'investimento_id' && $escolhida !== null && !isset($opcoes[$escolhida])) ? $vazio : false,
    'required' => false,
]);
$erroDoValor = ($form->getErrors()['valor'] ?? []) === [] ? null : (string)current($form->getErrors()['valor']);

$falta = match (true) {
    $contas === [] => ['Cadastre uma conta antes.', 'O dinheiro da aplicação sai de um banco ou da carteira, e volta para lá.', 'Cadastrar conta', '/pessoal/contas-bancarias/nova'],
    $aplicacoes === [] && $resgatar => ['Nada para resgatar', 'Nenhuma aplicação ativa tem saldo.', 'Ver investimentos', $lista],
    $aplicacoes === [] => ['Cadastre um investimento antes.', 'A primeira aplicação pode ser lançada junto com o cadastro.', 'Cadastrar investimento', "$lista/novo"],
    default => null,
};
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, [
    'url' => "$lista/movimentar/$aba$consulta",
    'class' => 'lancar movimentar',
    'novalidate' => true,
    'x-data' => 'movimentarConta',
    'x-on:input' => 'atualizar',
    'x-on:change' => 'atualizar',
    'data-aba' => $aba,
    'data-contas' => json_encode($saldos, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR),
    'data-aplicacoes' => json_encode($investidos, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR),
]) ?>
    <?= $this->Form->hidden('chave_envio', ['value' => $chave]) ?>

    <nav class="abas" aria-label="Tipo de movimentação">
        <?php foreach ([AplicacaoForm::APLICAR => 'Aplicar', AplicacaoForm::RESGATAR => 'Resgatar'] as $chaveDaAba => $rotulo) : ?>
            <a class="abas__aba" href="<?= h($this->Url->build("$lista/movimentar/$chaveDaAba$consulta")) ?>"<?= $chaveDaAba === $aba ? ' aria-current="page"' : '' ?>><?= h($rotulo) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($falta !== null) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => $falta[0],
            'texto' => $falta[1],
            'acao' => $this->element('botao', [
                'texto' => $falta[2],
                'icone' => null,
                'url' => $falta[3],
                'variacao' => 'principal',
                'imagem' => null,
                'tipo' => 'button',
                'desativado' => false,
                'carregando' => false,
                'atributos' => [],
            ]),
        ]) ?>
    <?php else : ?>
        <?= $this->element('valor_grande', [
            'nome' => 'valor',
            'rotulo' => $resgatar ? 'Valor do resgate, antes do imposto' : 'Valor',
            'valor' => (string)$form->getData('valor'),
            'erro' => $erroDoValor,
            'autofocus' => true,
        ]) ?>
        <?php if ($resgatar) : ?>
            <?= $escolha('investimento_id', 'Resgatar de', $opcoesDeAplicacao, 'Escolha a aplicação') ?>
            <?= $escolha('conta_id', 'O dinheiro vai para', $opcoesDeConta, 'Escolha a conta') ?>
            <?= $this->Form->control('imposto', [
                'label' => 'Imposto retido (opcional)',
                'inputmode' => 'decimal',
                'autocomplete' => 'off',
                'placeholder' => '0,00',
                'required' => false,
                'x-on:input' => 'mascararValor',
            ]) ?>
        <?php else : ?>
            <?= $escolha('conta_id', 'O dinheiro sai de', $opcoesDeConta, 'Escolha a conta') ?>
            <?= $escolha('investimento_id', 'Aplicar em', $opcoesDeAplicacao, 'Escolha a aplicação') ?>
        <?php endif; ?>
        <?= $this->Form->control('data', [
            'type' => 'date',
            'label' => 'Data',
            'max' => $hoje->format('Y-m-d'),
            'min' => (new Date(GravarLancamento::INICIO))->format('Y-m-d'),
            'required' => false,
        ]) ?>
        <?= $this->Form->control('descricao', [
            'label' => 'Descrição (opcional)',
            'placeholder' => 'Algo para lembrar depois',
            'maxlength' => 160,
            'autocomplete' => 'off',
            'required' => false,
        ]) ?>

        <div class="como-fica" data-como-fica hidden>
            <p class="como-fica__titulo" data-titulo></p>
            <ul class="como-fica__linhas" data-linhas></ul>
            <p class="como-fica__nota" data-nota></p>
        </div>

        <div class="lancar__acoes">
            <a class="botao botao--secundario" href="<?= h($this->Url->build($escolhida === null ? $lista : "$lista/$escolhida")) ?>">Cancelar</a>
            <button type="submit" class="botao botao--principal"><?= $resgatar ? 'Salvar resgate' : 'Salvar aplicação' ?></button>
        </div>
    <?php endif; ?>
<?= $this->Form->end() ?>
</div>
