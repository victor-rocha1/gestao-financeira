<?php
/**
 * Modal Atualizar saldo (HU-23; Figma: Co-investimento-atualizar-saldo e
 * Ce-investimento-atualizar-saldo), aberto pelo botão do topo das telas Investimentos e
 * detalhes de uma aplicação (no lugar do Lançar).
 *
 * O saldo é o da categoria (tipo da aplicação) no banco; com mais de uma aplicação nela, a
 * Action reparte o que rendeu, e a nota diz entre quais.
 *
 * Ao digitar, mostra quanto rendeu desde o último saldo (Alpine `atualizarSaldo`); sem
 * JavaScript, o texto sai pronto daqui. Pergunta se houve aporte ou resgate sem lançar.
 *
 * @var \App\View\AppView $this
 * @var array<string, array{nome: string, saldo: int, desde: string, nomes: list<string>}> $categorias ListaDeInvestimentos::atualizaveis(), com "desde" já escrito.
 * @var bool $fixa Uma categoria só (a da aplicação aberta): sem escolha, vai num campo escondido.
 * @var \Financeiro\Form\SaldoDoInvestimentoForm $form
 * @var string $url Para onde o formulário vai.
 * @var string $chave A chave do envio.
 * @var \Cake\I18n\Date $hoje
 * @var bool $aberto Abre sozinho (voltou com erro).
 */
use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Utility\Text;
use Financeiro\Form\SaldoDoInvestimentoForm;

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
$erro = fn(string $campo): ?string => isset($form->getErrors()[$campo]) ? (string)current($form->getErrors()[$campo]) : null;

// Uma categoria só (nos detalhes, ou a única da lista) já vem escolhida.
$escolhida = $fixa || count($categorias) === 1 ? array_key_first($categorias) : $form->getData('categoria');
$categoria = is_string($escolhida) ? $categorias[$escolhida] ?? null : null;
$desde = $categoria['desde'] ?? 'o último saldo';

// Com mais de uma aplicação na categoria: o saldo é a soma, e o que rendeu se reparte.
$repartido = fn(array $item): string => count($item['nomes']) < 2 ? '' : sprintf(
    'Some as aplicações desta categoria: %s. O que rendeu é repartido entre elas pelo saldo de cada uma.',
    Text::toList($item['nomes'], 'e'),
);
$nota = $categoria === null ? '' : $repartido($categoria);

// O mesmo texto que o Alpine escreve ao digitar.
$saldo = Dinheiro::deTexto((string)$form->getData('saldo'));
if ($categoria === null) {
    $rendeu = 'Escolha a categoria e digite o saldo';
} elseif ($saldo === null) {
    $rendeu = 'Digite o saldo para ver quanto rendeu desde ' . $desde;
} elseif ($saldo === $categoria['saldo']) {
    $rendeu = 'É o mesmo saldo de agora';
} else {
    $diferenca = $saldo - $categoria['saldo'];
    $rendeu = ($diferenca > 0 ? 'Rendeu ' : 'Caiu ') . Formatador::formatarMoeda(abs($diferenca)) . ' desde ' . $desde;
}

$resposta = (string)$form->getData('aporte_ou_resgate');
$chips = '<div class="chips">';
foreach ([SaldoDoInvestimentoForm::NAO => 'Não', SaldoDoInvestimentoForm::SIM => 'Sim'] as $valor => $rotulo) {
    $chips .= '<label class="chip"><input type="radio" class="chip__radio" name="aporte_ou_resgate" value="' . h($valor) . '"'
        . ($resposta === $valor ? ' checked' : '') . '> ' . h($rotulo) . '</label>';
}
$chips .= '</div>';
$erroDaResposta = $erro('aporte_ou_resgate');

// O formulário abre antes dos campos: é ele que dá a eles o digitado e os erros.
$abertura = $this->Form->create($form, [
    'url' => $url,
    'class' => 'atualizar-saldo',
    'novalidate' => true,
    'x-data' => 'atualizarSaldo',
    'x-on:input' => 'atualizar',
    'x-on:change' => 'atualizar',
    'data-categorias' => json_encode(
        array_map(fn(array $item): array => [
            'saldo' => $item['saldo'],
            'desde' => $item['desde'],
            'repartido' => $repartido($item),
        ], $categorias),
        JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR,
    ),
]);
$escolha = $fixa
    ? $this->Form->hidden('categoria', ['value' => (string)$escolhida])
    : $this->Form->control('categoria', [
        'type' => 'select',
        'label' => 'Categoria',
        'options' => array_map(fn(array $item): string => $item['nome'], $categorias),
        'empty' => count($categorias) > 1 ? 'Escolha a categoria' : false,
        'required' => false,
    ]);

$conteudo = '<p class="modal__texto">Copie o saldo que aparece no aplicativo do banco.</p>'
    . $abertura
    . $this->Form->hidden('chave_envio', ['value' => $chave])
    . $escolha
    . $this->Form->control('saldo', [
        'label' => ($fixa && $categoria !== null ? 'Saldo de ' . $categoria['nome'] . ' em ' : 'Saldo em ') . Formatador::formatarData($hoje),
        'inputmode' => 'decimal',
        'autocomplete' => 'off',
        'placeholder' => '0,00',
        'autofocus' => $fixa,
        'required' => false,
        'x-on:input' => 'mascarar',
    ])
    . '<p class="formulario__ajuda" data-repartido' . ($nota === '' ? ' hidden' : '') . '>' . h($nota) . '</p>'
    . '<div data-rendeu>' . $this->element('aviso_fixo', [
        'tipo' => 'info',
        'titulo' => $rendeu,
        'texto' => 'Entra como rendimento, não como receita.',
    ]) . '</div>'
    . '<fieldset class="atualizar-saldo__pergunta">'
    . '<legend class="campo__rotulo">Teve aporte ou resgate desde <span data-desde>' . h($desde) . '</span> que você não lançou?</legend>'
    . $chips
    . '<p class="formulario__ajuda" data-se-sim' . ($resposta === SaldoDoInvestimentoForm::SIM ? '' : ' hidden') . '>'
    . 'Lance o aporte ou o resgate antes: senão ele entra como rendimento. '
    . '<a href="' . h($this->Url->build('/pessoal/investimentos/movimentar/aplicar')) . '">Aplicar ou resgatar</a></p>'
    . ($erroDaResposta ? '<p class="campo__erro">' . h($erroDaResposta) . '</p>' : '')
    . '</fieldset>'
    . '<div class="modal__acoes">'
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'atributos' => ['x-on:click' => 'fechar']])
    . $botao(['texto' => 'Salvar saldo', 'tipo' => 'submit'])
    . '</div>'
    . $this->Form->end();

echo $this->element('modal', [
    'id' => 'atualizar-saldo',
    'titulo' => 'Atualizar saldo',
    'conteudo' => $conteudo,
    'vidro' => false,
    'aberto' => $aberto,
]);

// No topo, no lugar do Lançar (que abre o gasto): o Atualizar saldo, que abre este modal.
$this->set('lancarNoTopo', false);
$this->append('acoes', $botao([
    'texto' => 'Atualizar saldo',
    'atributos' => [
        'aria-haspopup' => 'dialog',
        'x-data' => 'modal',
        'data-modal' => 'atualizar-saldo',
        'x-on:click' => 'abrir',
    ],
]));
