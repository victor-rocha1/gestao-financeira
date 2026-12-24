<?php
/**
 * Nova conta fixa e edição (HU-31; protótipo em docs/prototipos/HU-31, config-1440). O tipo se
 * escolhe primeiro, por links (sem JavaScript): o formulário mostra só os campos dele. Na
 * edição, o tipo não muda. A fatura não tem valor nem dia: vêm do cartão e da fatura.
 *
 * @var \App\View\AppView $this
 * @var string $enderecoDoPerfil /pessoal ou /vr.
 * @var \Financeiro\Model\Entity\Recorrencia $recorrencia
 * @var \Financeiro\Enum\TipoRecorrencia $escolhido O tipo (não `tipo`, que é parâmetro dos elementos).
 * @var array<string, array<int, string>> $categorias Categorias de gasto, agrupadas pela principal.
 * @var array<string, array<int, string>> $ondePaga Contas e cartões ativos.
 * @var array<int, string> $cartoes Pela conta do cartão.
 * @var array<int, string> $investimentos
 * @var string $voltar A tela de onde veio (a lista ou, com `?volta=`, o Início ou Contas a pagar).
 */
$tipo = $escolhido;

$lista = $enderecoDoPerfil . '/contas-fixas';
$novo = $recorrencia->isNew();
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
$secao = fn(string $id, string $titulo, string $conteudo): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => null,
    'descricao' => null,
]);

$campos = $this->Form->create($recorrencia, ['url' => $this->request->getPath() . ($novo ? '?tipo=' . $tipo->value : ''), 'class' => 'formulario', 'novalidate' => true])
    . $this->Form->hidden('volta', ['value' => $voltar])
    . $this->element('Financeiro.campos_conta_fixa', compact('recorrencia', 'escolhido', 'categorias', 'ondePaga', 'cartoes', 'investimentos') + ['enderecoDoTipo' => $lista . '/nova']);
$campos .= '<div class="formulario__acoes">'
    . $botao(['texto' => $novo ? 'Cadastrar' : 'Salvar', 'tipo' => 'submit'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $voltar])
    . '</div>'
    . $this->Form->end();
?>
<div class="contas-formulario">
    <?= $secao('dados-da-conta-fixa', 'Dados', $campos) ?>
    <?php if (!$novo) : ?>
        <?= $secao('arquivar', 'Arquivar', '<div class="formulario"><p class="formulario__ajuda">Arquivar tira dos próximos meses; os meses que passaram continuam como estavam.</p>'
            . $this->Form->create(null, ['url' => "$lista/{$recorrencia->id}/arquivar", 'class' => 'formulario__acoes'])
            . $botao(['texto' => 'Arquivar', 'variacao' => 'secundario', 'tipo' => 'submit'])
            . $this->Form->end()
            . '</div>') ?>
    <?php endif; ?>
</div>
