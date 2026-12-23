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
 */
use App\Apoio\Formatador;
use Financeiro\Action\CadastrarRecorrencia;
use Financeiro\Enum\TipoRecorrencia;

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

// Os quatro tipos: links no novo, só o escolhido na edição.
$tipos = '';
foreach ($novo ? TipoRecorrencia::cases() : [$tipo] as $opcao) {
    $conteudo = '<strong>' . h($opcao->rotulo()) . '</strong><span>' . h($opcao->ajuda()) . '</span>';
    $classe = 'contas-fixas__tipo' . ($opcao === $tipo ? ' contas-fixas__tipo--ativo' : '');
    $tipos .= $novo
        ? '<a class="' . $classe . '" href="' . h($this->Url->build($lista . '/nova?tipo=' . $opcao->value)) . '"' . ($opcao === $tipo ? ' aria-current="true"' : '') . '>' . $conteudo . '</a>'
        : '<div class="' . $classe . '">' . $conteudo . '</div>';
}
$valor = $recorrencia->getInvalidField('valor')
    ?? ($recorrencia->get('valor_centavos') ? Formatador::formatarCampo((int)$recorrencia->get('valor_centavos')) : '');

$campos = $this->Form->create($recorrencia, ['url' => $this->request->getPath() . ($novo ? '?tipo=' . $tipo->value : ''), 'class' => 'formulario', 'novalidate' => true])
    . $this->Form->hidden('tipo', ['value' => $tipo->value])
    . '<div class="campo"><span class="campo__rotulo">Tipo</span><div class="contas-fixas__tipos">' . $tipos . '</div></div>'
    . $this->Form->control('nome', [
        'label' => 'Nome',
        'maxlength' => 80,
        'placeholder' => match ($tipo) {
            TipoRecorrencia::Fatura => 'Exemplo: Cartão de crédito',
            TipoRecorrencia::Aplicacao => 'Exemplo: Investimentos',
            TipoRecorrencia::Assinatura => 'Exemplo: Filmes',
            default => 'Exemplo: Internet',
        },
        'autocomplete' => 'off',
    ]);
if ($tipo === TipoRecorrencia::Fatura) {
    $campos .= $this->Form->control('conta_id', ['type' => 'select', 'label' => 'Cartão', 'options' => $cartoes, 'empty' => 'Escolha o cartão'])
        . '<p class="formulario__ajuda">O valor e o vencimento vêm da fatura do mês. Marca sozinha quando ela é paga.</p>';
} else {
    $campos .= '<div class="formulario__dupla">'
        . $this->Form->control('valor', [
            'type' => 'text',
            'label' => 'Valor previsto',
            'inputmode' => 'decimal',
            'placeholder' => '0,00',
            'autocomplete' => 'off',
            'value' => $valor,
        ])
        . $this->Form->control('dia_vencimento', [
            'type' => 'text',
            'label' => 'Dia',
            'inputmode' => 'numeric',
            'maxlength' => 2,
            'placeholder' => 'De 1 a 31',
            'autocomplete' => 'off',
        ])
        . '</div>';
    if ($tipo === TipoRecorrencia::Aplicacao) {
        $campos .= $this->Form->control('investimento_id', ['type' => 'select', 'label' => 'Investimento', 'options' => $investimentos, 'empty' => 'Escolha o investimento'])
            . '<p class="formulario__ajuda">Marca sozinha quando há uma aplicação nele no mês.</p>';
    } else {
        $campos .= $this->Form->control('conta_id', [
                'type' => 'select',
                'label' => $tipo === TipoRecorrencia::Assinatura ? 'Onde é cobrada' : 'Onde é paga',
                'options' => $ondePaga,
                'empty' => 'Não sei ainda',
                'required' => false,
            ])
            . '<p class="formulario__ajuda">Conta ou cartão; o lançamento já vem com ele. Com ele escolhido, só marca o gasto que saiu dele.</p>'
            . $this->Form->control('categoria_id', ['type' => 'select', 'label' => 'Categoria', 'options' => $categorias, 'empty' => 'Escolha a categoria'])
            . '<p class="formulario__ajuda">Marca sozinha quando há um gasto do mês nesta categoria.</p>';
        // Repetição, período e "valor varia" (HU-34 C1). Os meses vão como AAAA-MM.
        $mes = fn(string $campo, string $coluna): string => (string)($recorrencia->getInvalidField($campo)
            ?? ($recorrencia->get($coluna) ? $recorrencia->get($coluna)->format('Y-m') : ''));
        $anual = (int)$recorrencia->get('intervalo_meses') === 12;
        $campos .= $this->Form->control('repeticao', [
                'type' => 'select',
                'label' => 'Repete',
                'options' => ['mensal' => 'Todo mês', CadastrarRecorrencia::ANUAL => 'Todo ano, no primeiro mês'],
                'value' => $anual ? CadastrarRecorrencia::ANUAL : 'mensal',
            ])
            . '<div class="formulario__dupla">'
            . $this->Form->control('primeiro_mes', [
                'type' => 'month',
                'label' => 'Primeiro mês',
                'value' => $mes('primeiro_mes', 'inicia_em'),
                'required' => false,
            ])
            . $this->Form->control('ultimo_mes', [
                'type' => 'month',
                'label' => 'Último mês',
                'value' => $mes('ultimo_mes', 'termina_em'),
                'required' => false,
            ])
            . '</div>'
            . '<p class="formulario__ajuda">Sem último mês, vale até você arquivar. Mudar a regra só muda as contas que ainda não foram pagas.</p>'
            . '<input type="hidden" name="valor_varia" value="0">'
            . '<label class="formulario__opcao"><input type="checkbox" name="valor_varia" value="1"' . ($recorrencia->get('valor_varia') ? ' checked' : '') . '>'
            . '<span>O valor varia (como a conta de luz): o previsto é uma estimativa</span></label>';
    }
}
$campos .= '<div class="formulario__acoes">'
    . $botao(['texto' => $novo ? 'Cadastrar' : 'Salvar', 'tipo' => 'submit'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $lista])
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
