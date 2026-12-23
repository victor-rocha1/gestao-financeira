<?php
/**
 * Nova conta avulsa (HU-34 C5): a que não se repete, como o IPVA ou uma consulta. Entra em
 * Contas a pagar no mês do vencimento.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\ContaAPagar $conta
 * @var array<string, array<int, string>> $categorias
 * @var array<int, string> $contas
 */
use App\Apoio\Formatador;

$lista = '/pessoal/contas-a-pagar';
$valor = $conta->getInvalidField('valor')
    ?? ($conta->get('valor_centavos') ? Formatador::formatarCampo((int)$conta->get('valor_centavos')) : '');
$botao = fn(array $dados): string => $this->element('botao', $dados + [
    'variacao' => 'principal',
    'icone' => null,
    'imagem' => null,
    'tipo' => 'button',
    'url' => null,
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);
$campos = $this->Form->create($conta, ['url' => $lista . '/nova', 'class' => 'formulario', 'novalidate' => true])
    . $this->Form->control('nome', ['label' => 'Nome', 'maxlength' => 80, 'placeholder' => 'Exemplo: IPVA', 'autocomplete' => 'off'])
    . '<div class="formulario__dupla">'
    . $this->Form->control('valor', [
        'type' => 'text',
        'label' => 'Valor',
        'inputmode' => 'decimal',
        'placeholder' => '0,00',
        'autocomplete' => 'off',
        'value' => $valor,
    ])
    . $this->Form->control('vence_em', ['type' => 'date', 'label' => 'Vence em', 'required' => false])
    . '</div>'
    . $this->Form->control('categoria_id', ['type' => 'select', 'label' => 'Categoria', 'options' => $categorias, 'empty' => 'Escolha a categoria'])
    . $this->Form->control('conta_id', ['type' => 'select', 'label' => 'De onde vai sair', 'options' => $contas, 'empty' => 'Não sei ainda', 'required' => false])
    . $this->Form->control('descricao', ['label' => 'Observação', 'maxlength' => 160, 'required' => false, 'autocomplete' => 'off'])
    . '<div class="formulario__acoes">'
    . $botao(['texto' => 'Cadastrar', 'tipo' => 'submit'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $lista])
    . '</div>'
    . $this->Form->end();
?>
<div class="contas-formulario">
    <?= $this->element('secao', [
        'id' => 'dados-da-conta',
        'titulo' => 'Dados',
        'conteudo' => $campos,
        'complemento' => null,
        'descricao' => null,
    ]) ?>
</div>
