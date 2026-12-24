<?php
/**
 * Nova conta avulsa e a correção dela (HU-34 C5): a que não se repete, como o IPVA ou uma consulta. Entra em
 * Contas a pagar no mês do vencimento.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\ContaAPagar $conta
 * @var array<string, array<int, string>> $categorias
 * @var array<int, string> $contas
 * @var string $voltar A lista ou a tela de onde veio (`?volta=`).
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
$nova = $conta->isNew();
$campos = $this->Form->create($conta, ['url' => $lista . ($nova ? '/nova' : '/avulsas/' . $conta->id . '/editar'), 'class' => 'formulario', 'novalidate' => true])
    . $this->Form->hidden('volta', ['value' => $voltar])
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
    . $botao(['texto' => $nova ? 'Cadastrar' : 'Salvar', 'tipo' => 'submit'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $voltar])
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
