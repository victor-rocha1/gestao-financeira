<?php
/**
 * Pagar a fatura (HU-18). O Figma não tem a tela: segue Movimentar conta (Co-conta-retirada).
 * O valor começa com o que falta; pagar menos numa fatura fechada leva o restante para a
 * seguinte, com os juros informados.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\PagarFaturaForm $form
 * @var array<string, mixed> $fatura FaturasDoCartao::fatura()
 * @var string $endereco A fatura.
 * @var string $chave
 * @var \Cake\I18n\Date $hoje
 * @var array<int, string> $contas Bancos e carteira ativos.
 * @var array<string, array<int, string>> $categorias As de gasto, pela principal.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\GravarLancamento;
use Financeiro\Service\FaturasDoCartao;

$erro = fn(string $campo): ?string => ($form->getErrors()[$campo] ?? []) === [] ? null : (string)current($form->getErrors()[$campo]);
// Juros só fazem sentido no parcial de uma fatura que já fechou.
$fechada = !$fatura['fecha_em']->greaterThan($hoje);
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, ['url' => $endereco . '/pagar', 'class' => 'lancar pagar', 'novalidate' => true]) ?>
    <?= $this->Form->hidden('chave_envio', ['value' => $chave]) ?>
    <p class="pagar__falta"><?= h(sprintf(
        'Falta pagar %s, %s %s.',
        Formatador::formatarMoeda($fatura['falta']),
        FaturasDoCartao::vencimento($fatura['situacao']),
        Formatador::formatarData($fatura['vence_em']),
    )) ?></p>

    <?= $this->element('valor_grande', [
        'nome' => 'valor',
        'rotulo' => 'Valor pago',
        'valor' => (string)$form->getData('valor'),
        'erro' => $erro('valor'),
        'autofocus' => true,
    ]) ?>
    <?= $this->Form->control('conta_id', [
        'type' => 'select',
        'label' => 'Saiu de',
        'options' => $contas,
        'empty' => 'Escolha a conta',
        'required' => false,
    ]) ?>
    <?= $this->Form->control('data', [
        'type' => 'date',
        'label' => 'Data do pagamento',
        'max' => $hoje->format('Y-m-d'),
        'min' => (new Date(GravarLancamento::INICIO))->format('Y-m-d'),
        'required' => false,
    ]) ?>

    <?php if ($fechada) : ?>
        <fieldset class="pagar__parcial">
            <legend class="campo__rotulo">Se pagar só uma parte</legend>
            <p class="formulario__ajuda">O restante passa para a fatura seguinte. Os juros que o banco cobrar entram nela como gasto.</p>
            <div class="formulario__dupla">
                <?= $this->Form->control('juros', [
                    'label' => 'Juros (opcional)',
                    'inputmode' => 'decimal',
                    'placeholder' => '0,00',
                    'autocomplete' => 'off',
                    'required' => false,
                ]) ?>
                <?= $this->Form->control('juros_categoria_id', [
                    'type' => 'select',
                    'label' => 'Categoria dos juros',
                    'options' => $categorias,
                    'empty' => 'Escolha a categoria',
                    'required' => false,
                ]) ?>
            </div>
        </fieldset>
    <?php endif; ?>

    <div class="lancar__acoes">
        <a class="botao botao--secundario" href="<?= h($this->Url->build($endereco)) ?>">Cancelar</a>
        <button type="submit" class="botao botao--principal">Pagar fatura</button>
    </div>
<?= $this->Form->end() ?>
</div>
