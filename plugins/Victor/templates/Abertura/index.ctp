<?php
/**
 * Abertura (HU-14 e HU-32; Figma: Co-abertura- e Ce-abertura-): o passo atual, o quadro do
 * patrimônio inicial e os 8 passos. Tudo se cadastra, corrige e tira dentro do passo, sem sair
 * daqui. Travada, mostra o Reabrir no lugar dos campos.
 *
 * @var \App\View\AppView $this
 * @var int $passo
 * @var array<string, mixed> $posicao PosicaoDeAbertura::ler()
 * @var array{contas: list<array{nome: string, valor: int}>, faturas: int, outros: int, livre: int}|null $paraGastar
 *   O disponível que o Início vai mostrar. Só no último passo, antes de travar.
 * @var list<\Financeiro\Model\Entity\Conta> $contas Bancos e carteiras.
 * @var list<\Financeiro\Model\Entity\Conta> $pessoas
 * @var list<array{cartao: \Financeiro\Model\Entity\Cartao, fechada: \Cake\I18n\Date|null, aberta: \Cake\I18n\Date}> $cartoes
 * @var list<\Financeiro\Model\Entity\Investimento> $investimentos
 * @var array<string, array<int, string>> $categorias De gasto, pela principal.
 * @var \Financeiro\Form\CompraDaAberturaForm $compra
 * @var string $chave A chave do envio da compra parcelada.
 * @var list<\Financeiro\Model\Entity\Recorrencia> $recorrencias Contas fixas e assinaturas em vigor.
 * @var array{item: \Cake\Datasource\EntityInterface, corrigindo: int|null, campos: array<string, mixed>}|null $adicionar
 *   O bloco de adicionar do passo. Nulo no 4, no 7, no 8 e com a Abertura travada.
 * @var array<string, mixed> $tetos OrcamentoDoMes::camposDosTetos(). Só no passo 7, antes de travar.
 * @var int $quantosTetos Os que valem hoje, das categorias e das faturas.
 * @var bool $pedidoDoTipo O tipo da conta fixa veio no endereço: o bloco já abre.
 * @var array<string, string> $erros Pelo nome do campo.
 * @var array<string, mixed> $textos O que foi enviado, para mostrar de novo no erro.
 * @var callable $campo Centavos => texto do campo ("1.234,56", vazio se zero).
 */
use App\Apoio\Formatador;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Form\AberturaForm;
use Financeiro\Service\CicloDoCartao;
use Financeiro\Service\PosicaoDeAbertura;

$abertura = '/pessoal/abertura';
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$data = fn($dia): string => $dia->format('d/m/Y');
$feito = $posicao['passo'];
$travada = $posicao['travada'];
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
// Um campo de dinheiro. No erro, volta o que foi digitado; senão, o valor guardado.
$dinheiro = function (string $nome, string $rotulo, string $enviado, int $guardado) use ($erros, $campo): string {
    $id = 'campo-' . preg_replace('/[^0-9a-z]+/', '-', $nome);
    $erro = $erros[$nome] ?? null;
    $valor = $erros === [] && $this->getRequest()->is('get') ? $campo($guardado) : $enviado;
    $html = '<div class="campo abertura__campo' . ($erro ? ' campo--erro' : '') . '">'
        . '<label class="campo__rotulo" for="' . h($id) . '">' . h($rotulo) . '</label>'
        . '<input type="text" id="' . h($id) . '" name="' . h($nome) . '" inputmode="decimal" autocomplete="off" placeholder="0,00"'
        . ' value="' . h($valor) . '" x-on:input="mascararValor"'
        . ($erro ? ' aria-invalid="true" aria-describedby="' . h($id) . '-erro"' : '') . '>';
    if ($erro) {
        $html .= '<p class="campo__erro" id="' . h($id) . '-erro">' . h($erro) . '</p>';
    }

    return $html . '</div>';
};
// Passo 5: se o investimento já estava no saldo digitado no passo 1, ele sai de lá. Só pergunta
// quando há conta com saldo.
$contasComSaldo = array_values(array_filter($contas, fn($conta): bool => ($posicao['saldos'][$conta->id] ?? 0) > 0));
$jaEstavaNaConta = function (string $nome, string $enviado, string $guardado) use ($erros, $contasComSaldo): string {
    if ($contasComSaldo === []) {
        return '';
    }
    $id = 'campo-' . preg_replace('/[^0-9a-z]+/', '-', $nome);
    $erro = $erros[$nome] ?? null;
    $escolhida = $this->getRequest()->is('get') ? $guardado : $enviado;
    $opcoes = ['' => 'Escolha', AberturaForm::FORA => 'Não, estava fora do saldo'];
    foreach ($contasComSaldo as $conta) {
        $opcoes[$conta->id] = 'Sim, no saldo de ' . $conta->nome . ' (descontar de lá)';
    }
    $html = '<div class="campo abertura__campo' . ($erro ? ' campo--erro' : '') . '">'
        . '<label class="campo__rotulo" for="' . h($id) . '">Já estava no saldo que você digitou no passo 1?</label>'
        . '<select id="' . h($id) . '" name="' . h($nome) . '"' . ($erro ? ' aria-invalid="true" aria-describedby="' . h($id) . '-erro"' : '') . '>';
    foreach ($opcoes as $valor => $texto) {
        $html .= '<option value="' . h((string)$valor) . '"' . ((string)$valor === $escolhida ? ' selected' : '') . '>' . h($texto) . '</option>';
    }
    $html .= '</select>';
    if ($erro) {
        $html .= '<p class="campo__erro" id="' . h($id) . '-erro">' . h($erro) . '</p>';
    }

    return $html . '</div>';
};
// O primeiro botão do formulário é o do Enter: guarda e fica no passo. Sem ele, o Enter
// apertaria o "Continuar depois".
$botaoDoEnter = '<button type="submit" class="sr-only" name="adicionar" value="se-preenchido" tabindex="-1" aria-hidden="true">Guardar</button>';
$acoes = '<div class="abertura__acoes">'
    . $botao(['texto' => 'Continuar depois', 'variacao' => 'secundario', 'tipo' => 'submit', 'atributos' => ['name' => 'depois', 'value' => '1']])
    . $botao(['texto' => 'Salvar e continuar', 'tipo' => 'submit'])
    . '</div>';
// O formulário do passo: só seguir (4) ou com os campos e o bloco de adicionar.
$formulario = fn(string $campos = ''): string => $this->Form->create($adicionar['item'] ?? null, [
    'url' => $abertura . '/' . $passo,
    'class' => 'abertura__formulario',
    'novalidate' => true,
    'x-data' => 'abertura',
]) . $botaoDoEnter . $campos . $acoes . $this->Form->end();
// O bloco de adicionar (ou corrigir) do passo, dentro do formulário dele.
$blocoDeAdicionar = function (string $titulo, string $campos, bool $aberto) use ($adicionar, $botao, $abertura, $passo, $textos, $erros, $pedidoDoTipo): string {
    if ($adicionar === null) {
        return '';
    }
    $corrigindo = $adicionar['corrigindo'];
    $preenchido = false;
    foreach (['nome', 'novo_saldo', 'novo_valor'] as $campo) {
        $preenchido = $preenchido || trim((string)($textos[$campo] ?? '')) !== '';
    }
    $aberto = $aberto || $corrigindo !== null || $preenchido || $pedidoDoTipo || $adicionar['item']->hasErrors()
        || isset($erros['novo_saldo']) || isset($erros['novo_valor']) || isset($erros['novo_conta']);
    if ($corrigindo !== null) {
        $titulo = 'Corrigir ' . ($adicionar['item']->get('nome') ?? '');
    }

    return '<details class="abertura__adicionar" id="adicionar"' . ($aberto ? ' open' : '') . ($corrigindo !== null ? ' data-mostrar' : '') . '>'
        . '<summary class="abertura__abrir">' . $this->element('icone', ['nome' => $corrigindo !== null ? 'pencil-simple' : 'plus']) . '<span>' . h($titulo) . '</span></summary>'
        . '<div class="formulario">'
        . ($corrigindo !== null ? '<input type="hidden" name="corrigindo" value="' . $corrigindo . '">' : '')
        . $campos
        . '<div class="formulario__acoes">'
        . $botao(['texto' => $corrigindo !== null ? 'Salvar correção' : 'Adicionar', 'icone' => 'check', 'variacao' => 'secundario', 'tipo' => 'submit', 'atributos' => ['name' => 'adicionar', 'value' => '1']])
        . ($corrigindo !== null ? $botao(['texto' => 'Cancelar', 'variacao' => 'discreto', 'url' => $abertura . '/' . $passo]) : '')
        . '</div></div></details>';
};
// Os campos do cadastro são montados antes do formulário do passo: o create() dá a eles os
// valores e os erros do item, e o formulário de verdade abre depois, com o mesmo item.
$camposDoNovo = function (string $elemento, array $dados) use ($adicionar): string {
    $this->Form->create($adicionar['item']);
    $campos = $this->element($elemento, $dados);
    $this->Form->end();

    return $campos;
};
// Corrigir e Tirar de um item: são botões do formulário, então guardam o que já foi digitado.
$acoesDoItem = fn(int $id, string $nome): string => '<div class="abertura__item-acoes">'
    . $botao(['texto' => 'Corrigir', 'icone' => 'pencil-simple', 'variacao' => 'discreto', 'tipo' => 'submit', 'atributos' => ['name' => 'corrigir', 'value' => (string)$id, 'aria-label' => 'Corrigir ' . $nome]])
    . $botao(['texto' => 'Tirar', 'icone' => 'trash', 'variacao' => 'discreto', 'tipo' => 'submit', 'atributos' => ['name' => 'tirar', 'value' => (string)$id, 'aria-label' => 'Tirar ' . $nome . ' da Abertura']])
    . '</div>';
$itemDoPasso = fn(string $conteudo, int $id, string $nome): string => '<div class="abertura__item">' . $conteudo . $acoesDoItem($id, $nome) . '</div>';
$enviado = fn(string $grupo, int|string ...$chaves): string => (string)array_reduce(
    $chaves,
    fn($nivel, int|string $chave) => is_array($nivel) ? ($nivel[$chave] ?? '') : '',
    $textos[$grupo] ?? '',
);
$vazio = fn(string $titulo, string $texto, string $acao, string $url): string => $this->element('estado_vazio', [
    'titulo' => $titulo,
    'texto' => $texto,
    'acao' => $botao(['texto' => $acao, 'icone' => 'plus', 'variacao' => 'secundario', 'url' => $url]),
]);
$nomeDoCartao = [];
foreach ($cartoes as $item) {
    $nomeDoCartao[$item['cartao']->id] = (string)$item['cartao']->conta?->nome;
}
$semFatura = $posicao['totalCartoes'] - $posicao['totalParcelas'];
$parceladas = count($posicao['parceladas']);
$cadastradas = count($recorrencias);

// O que ficou em branco, para conferir no último passo.
$avisos = [];
foreach ($contas as $conta) {
    if (($posicao['saldos'][$conta->id] ?? 0) === 0) {
        $avisos[] = $conta->nome . ' está com saldo zero.';
    }
}
foreach ($cartoes as $item) {
    if (array_sum($posicao['cartoes'][$item['cartao']->id] ?? []) === 0) {
        $avisos[] = $nomeDoCartao[$item['cartao']->id] . ' está sem fatura.';
    }
}
foreach ($investimentos as $investimento) {
    if (($posicao['investimentos'][$investimento->id] ?? 0) === 0) {
        $avisos[] = $investimento->conta?->nome . ' está com saldo zero.';
    }
}

$passos = [
    1 => ['titulo' => 'Contas e saldos', 'descricao' => $feito > 1 ? $moeda($posicao['totalContas']) : 'A preencher'],
    2 => ['titulo' => 'Dinheiro de outras pessoas', 'descricao' => $feito > 2
        ? ($posicao['totalTerceiros'] > 0 ? $moeda($posicao['totalTerceiros']) . ' de outras pessoas' : 'Nada a separar')
        : 'A preencher'],
    3 => ['titulo' => 'Cartões', 'descricao' => $feito > 3 ? ($semFatura > 0 ? $moeda($semFatura) . ' em faturas' : 'Sem fatura') : 'A preencher'],
    4 => ['titulo' => 'Parcelas em andamento', 'descricao' => $feito > 4
        ? ($parceladas > 0 ? $parceladas . ($parceladas === 1 ? ' compra, ' : ' compras, ') . $moeda($posicao['totalParcelas']) : 'Nenhuma')
        : 'A preencher'],
    5 => ['titulo' => 'Investimentos', 'descricao' => $feito > 5 ? ($investimentos !== [] ? $moeda($posicao['totalInvestimentos']) : 'Nenhum') : 'A preencher'],
    6 => ['titulo' => 'Contas fixas', 'descricao' => $feito > 6 ? ($cadastradas > 0 ? $cadastradas . ($cadastradas === 1 ? ' cadastrada' : ' cadastradas') : 'Nenhuma') : 'A preencher'],
    7 => ['titulo' => 'Tetos de gasto', 'descricao' => $quantosTetos > 0
        ? $quantosTetos . ($quantosTetos === 1 ? ' teto' : ' tetos')
        : ($feito > 7 || $travada ? 'Nenhum' : 'Opcional')],
    8 => ['titulo' => 'Conferir e começar', 'descricao' => $travada ? 'Concluída' : 'A conferir'],
];
$titulos = [
    1 => 'contas e saldos',
    2 => 'dinheiro de outras pessoas',
    3 => 'cartões',
    4 => 'parcelas em andamento',
    5 => 'investimentos',
    6 => 'contas fixas',
    7 => 'tetos de gasto',
    8 => 'conferir e começar',
];
?>
<div class="abertura">
    <section class="abertura__painel abertura__passo" aria-labelledby="passo-titulo">
        <h2 class="abertura__titulo" id="passo-titulo">Passo <?= $passo ?> de <?= PosicaoDeAbertura::PASSOS ?>: <?= h($titulos[$passo]) ?></h2>
        <?php if ($travada) : ?>
            <p class="abertura__texto">A Abertura está concluída e os saldos de 31/12/2026 estão travados. Para mudar algum valor, reabra: fica registrado no histórico.</p>
            <div class="abertura__acoes">
                <?= $botao(['texto' => 'Reabrir a Abertura', 'icone' => 'lock-open', 'variacao' => 'secundario', 'atributos' => [
                    'aria-haspopup' => 'dialog',
                    'x-data' => 'modal',
                    'data-modal' => 'confirmar-reabrir',
                    'x-on:click' => 'abrir',
                ]]) ?>
            </div>
            <?php
            $confirmar = '<p class="modal__texto">Os valores de 31/12/2026 voltam a mudar. A reabertura fica no histórico; ao terminar, comece de novo no passo 8.</p>'
                . $this->Form->create(null, ['url' => $abertura . '/reabrir', 'class' => 'modal__acoes'])
                . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus']])
                . $botao(['texto' => 'Reabrir', 'tipo' => 'submit'])
                . $this->Form->end();
            ?>
            <?= $this->element('modal', ['id' => 'confirmar-reabrir', 'titulo' => 'Reabrir a Abertura?', 'conteudo' => $confirmar, 'vidro' => false]) ?>
        <?php endif; ?>

        <?php if ($passo === 1) : ?>
            <p class="abertura__texto">Onde o seu dinheiro estava em 31 de dezembro de 2026. Adicione cada banco e a carteira, com o saldo que o banco mostrava nesse dia. O que você cadastrar aqui já aparece no resto do sistema.</p>
            <p class="abertura__nota">Cartão de crédito entra no passo 3, e dinheiro aplicado (CDB, porquinho, ações), no passo 5. Se o saldo do banco já soma as aplicações, pode digitar o total: no passo 5 você diz o que está investido e o sistema desconta.</p>
            <p class="abertura__nota">Dinheiro de reserva, que você não quer gastar no mês, também entra no passo 5. O que fica na conta conta como disponível.</p>
            <?php if (!$travada) : ?>
                <?php
                $campos = '';
                foreach ($contas as $conta) {
                    $campos .= $itemDoPasso(
                        $dinheiro("saldos[{$conta->id}]", $conta->nome . ' (' . TipoConta::from($conta->tipo)->aposto() . ')', $enviado('saldos', $conta->id), $posicao['saldos'][$conta->id] ?? 0),
                        $conta->id,
                        $conta->nome,
                    );
                    $investido = $posicao['investidoDaConta'][$conta->id] ?? 0;
                    if ($investido > 0) {
                        $campos .= '<p class="abertura__ajuda">' . h(sprintf(
                            'Deste total, %s estão investidos (passo 5). Na conta ficam %s.',
                            $moeda($investido),
                            $moeda($posicao['saldos'][$conta->id] - $investido),
                        )) . '</p>';
                    }
                }
                $novo = $camposDoNovo('campos_conta', $adicionar['campos']);
                if ($adicionar['corrigindo'] === null) {
                    $novo .= $dinheiro('novo_saldo', 'Quanto tinha em 31/12/2026', $enviado('novo_saldo'), 0);
                }
                $campos .= $blocoDeAdicionar($contas === [] ? 'Adicionar a primeira conta' : 'Adicionar outra conta', $novo, $contas === []);
                ?>
                <?= $formulario($campos) ?>
            <?php endif; ?>

        <?php elseif ($passo === 2) : ?>
            <p class="abertura__texto">Só para quem guarda dinheiro de alguém, como o da mãe. Ele está dentro do saldo do seu banco, mas não é seu: aqui você diz quanto é, e ele sai do seu patrimônio. Se não é o seu caso, é só salvar e continuar.</p>
            <?php if (!$travada) : ?>
                <?php
                $campos = '';
                if ($contasComSaldo === []) {
                    $campos .= '<p class="abertura__nota">Nenhuma conta com saldo. Informe os saldos no <a href="'
                        . h($this->Url->build($abertura . '/1')) . '">passo 1</a> antes.</p>';
                }
                foreach ($pessoas as $pessoa) {
                    $valores = '<fieldset class="abertura__pessoa"><legend class="abertura__subtitulo">De ' . h($pessoa->nome) . '</legend>';
                    foreach ($contasComSaldo as $conta) {
                        $valores .= $dinheiro(
                            "terceiros[{$pessoa->id}][{$conta->id}]",
                            'Guardado em ' . $conta->nome,
                            $enviado('terceiros', $pessoa->id, $conta->id),
                            $posicao['terceiros'][$pessoa->id][$conta->id] ?? 0,
                        );
                    }
                    $campos .= $itemDoPasso($valores . '</fieldset>', $pessoa->id, $pessoa->nome);
                }
                $novo = $camposDoNovo('campos_conta', $adicionar['campos']);
                if ($adicionar['corrigindo'] === null) {
                    $novo .= $dinheiro('novo_valor', 'Quanto era dela em 31/12/2026', $enviado('novo_valor'), 0);
                }
                $campos .= $blocoDeAdicionar($pessoas === [] ? 'Adicionar uma pessoa' : 'Adicionar outra pessoa', $novo, false);
                ?>
                <?= $formulario($campos) ?>
            <?php endif; ?>

        <?php elseif ($passo === 3) : ?>
            <p class="abertura__texto">O cartão de crédito não guarda dinheiro: ele mostra quanto você deve. Cadastre cada um e informe a dívida dele em 31/12/2026. Se não tem cartão, é só salvar e continuar.</p>
            <p class="abertura__nota">Informe sem as parcelas que ainda vão cair (essas entram no passo 4). A fatura fechada é a que já fechou e vence em janeiro; a aberta é a que recebeu as compras depois do último fechamento.</p>
            <?php
            $campos = '';
            foreach ($cartoes as $doCartao) {
                $cartao = $doCartao['cartao'];
                $faturas = '';
                $ciclo = new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento);
                $faturas .= '<fieldset class="abertura__pessoa"><legend class="abertura__subtitulo">' . h($nomeDoCartao[$cartao->id]) . '</legend>';
                if ($doCartao['fechada'] !== null) {
                    $faturas .= $dinheiro(
                        "cartoes[{$cartao->id}][fechada]",
                        'Fatura fechada, vence ' . $data($ciclo->vencimento($doCartao['fechada'])),
                        $enviado('cartoes', $cartao->id, 'fechada'),
                        $posicao['cartoes'][$cartao->id]['fechada'] ?? 0,
                    );
                }
                $faturas .= $dinheiro(
                    "cartoes[{$cartao->id}][aberta]",
                    'Fatura aberta, fecha ' . $data($ciclo->fechamento($doCartao['aberta'])),
                    $enviado('cartoes', $cartao->id, 'aberta'),
                    $posicao['cartoes'][$cartao->id]['aberta'] ?? 0,
                );
                $campos .= $itemDoPasso($faturas . '</fieldset>', $cartao->id, $nomeDoCartao[$cartao->id]);
            }
            if ($adicionar !== null) {
                $novo = $camposDoNovo('Financeiro.campos_cartao', $adicionar['campos']);
                $campos .= $blocoDeAdicionar($cartoes === [] ? 'Adicionar um cartão' : 'Adicionar outro cartão', $novo, false);
            }
            ?>
            <?= $travada ? '' : $formulario($campos) ?>

        <?php elseif ($passo === 4) : ?>
            <p class="abertura__texto">Compras parceladas de antes de 2027 que ainda têm parcelas para cair. Cada parcela que falta entra numa fatura, a partir da aberta, e conta como gasto do mês em que cai.</p>
            <?php if ($posicao['parceladas'] !== []) : ?>
                <?php
                $lista = '';
                foreach ($posicao['parceladas'] as $parcelada) {
                    $lista .= '<div class="abertura__compra">' . $this->element('linha', [
                        'titulo' => (string)$parcelada['descricao'],
                        'descricao' => ($nomeDoCartao[$parcelada['cartao_id']] ?? 'Cartão') . ', comprada em ' . $data($parcelada['data'])
                            . ', faltam ' . $parcelada['faltam'] . ' de ' . $parcelada['total'] . ' parcelas de ' . $moeda($parcelada['parcela']),
                        'icone' => 'credit-card',
                        'cor' => 'principal',
                        'url' => null,
                        'tipo' => null,
                        'valor' => $moeda($parcelada['falta_pagar']),
                        'complemento' => null,
                        'atributos' => [],
                    ]);
                    if (!$travada) {
                        $lista .= $botao(['texto' => 'Corrigir', 'icone' => 'pencil-simple', 'variacao' => 'discreto', 'url' => $abertura . '/4?corrigir=' . $parcelada['id'] . '#compra-titulo', 'atributos' => [
                            'aria-label' => 'Corrigir ' . $parcelada['descricao'],
                        ]])
                            . $this->Form->create(null, ['url' => $abertura . '/compras/' . $parcelada['id'] . '/excluir'])
                            . $botao(['texto' => 'Tirar', 'icone' => 'trash', 'variacao' => 'discreto', 'tipo' => 'submit', 'atributos' => [
                                'aria-label' => 'Tirar ' . $parcelada['descricao'] . ' da Abertura',
                            ]])
                            . $this->Form->end();
                    }
                    $lista .= '</div>';
                }
                ?>
                <?= $this->element('secao', [
                    'id' => 'parceladas',
                    'titulo' => 'Compras parceladas',
                    'descricao' => $parceladas . ($parceladas === 1 ? ' compra, ' : ' compras, ') . $moeda($posicao['totalParcelas']) . ' a pagar',
                    'complemento' => null,
                    'conteudo' => $lista,
                ]) ?>
            <?php endif; ?>
            <?php if ($cartoes === []) : ?>
                <?= $vazio('Nenhum cartão cadastrado.', 'As compras parceladas ficam num cartão. Sem cartão, é só continuar.', 'Ir para o passo 3', $abertura . '/3') ?>
            <?php elseif (!$travada) : ?>
                <?= $this->Form->create($compra, ['url' => $abertura . '/compras', 'class' => 'formulario abertura__formulario', 'novalidate' => true, 'x-data' => 'abertura']) ?>
                    <?php $corrigindo = is_numeric($compra->getData('substitui')); ?>
                    <h3 class="abertura__subtitulo" id="compra-titulo"><?= $corrigindo ? 'Corrigir compra parcelada' : 'Adicionar compra parcelada' ?></h3>
                    <?= $this->Form->hidden('chave_envio', ['value' => $compra->getData('chave_envio') ?: $chave]) ?>
                    <?= $corrigindo ? $this->Form->hidden('substitui') : '' ?>
                    <?= $this->Form->control('descricao', ['label' => 'O que foi comprado', 'maxlength' => 160, 'required' => false]) ?>
                    <div class="formulario__dupla">
                        <?= $this->Form->control('cartao_id', ['type' => 'select', 'label' => 'Cartão', 'options' => $nomeDoCartao, 'empty' => count($nomeDoCartao) === 1 ? false : 'Escolha', 'required' => false]) ?>
                        <?= $this->Form->control('categoria_id', ['type' => 'select', 'label' => 'Categoria', 'options' => $categorias, 'empty' => 'Escolha', 'required' => false]) ?>
                    </div>
                    <div class="formulario__dupla">
                        <?= $this->Form->control('data', ['type' => 'date', 'label' => 'Data da compra', 'max' => GravarLancamento::ABERTURA, 'required' => false]) ?>
                        <?= $this->Form->control('valor_parcela', ['type' => 'text', 'label' => 'Valor da parcela', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'placeholder' => '0,00', 'x-on:input' => 'mascararValor', 'required' => false]) ?>
                    </div>
                    <div class="formulario__dupla">
                        <?= $this->Form->control('total', ['type' => 'number', 'label' => 'Total de parcelas', 'min' => 2, 'max' => 48, 'required' => false]) ?>
                        <?= $this->Form->control('faltam', ['type' => 'number', 'label' => 'Quantas faltam', 'min' => 1, 'max' => 48, 'required' => false, 'aria-describedby' => 'faltam-ajuda']) ?>
                    </div>
                    <p class="abertura__ajuda" id="faltam-ajuda">Conte só as parcelas que ainda não estão na fatura fechada: a que já fechou entra no passo 3, com o total dela.</p>
                    <div class="abertura__acoes">
                        <?php if ($corrigindo) : ?>
                            <?= $botao(['texto' => 'Cancelar', 'variacao' => 'discreto', 'url' => $abertura . '/4']) ?>
                            <?= $botao(['texto' => 'Salvar correção', 'icone' => 'check', 'variacao' => 'secundario', 'tipo' => 'submit']) ?>
                        <?php else : ?>
                            <?= $botao(['texto' => 'Adicionar compra', 'icone' => 'plus', 'variacao' => 'secundario', 'tipo' => 'submit']) ?>
                        <?php endif; ?>
                    </div>
                <?= $this->Form->end() ?>
            <?php endif; ?>
            <?= $travada ? '' : $formulario() ?>

        <?php elseif ($passo === 5) : ?>
            <p class="abertura__texto">O dinheiro aplicado: CDB, porquinho, reserva de emergência, ações. Adicione cada um com o saldo que o banco mostrava em 31/12/2026. Se não tem, é só salvar e continuar.</p>
            <p class="abertura__nota">Investimento fica separado: nunca soma no dinheiro disponível do mês. Se ele já estava dentro do saldo que você digitou no passo 1, diga em qual conta: o sistema desconta de lá e não conta duas vezes.</p>
            <?php foreach ($contasComSaldo as $conta) : ?>
                <?php $investido = $posicao['investidoDaConta'][$conta->id] ?? 0; ?>
                <?php if ($investido > 0) : ?>
                    <p class="abertura__texto"><?= h(sprintf(
                        '%s: %s no passo 1, menos %s investidos. Na conta ficam %s.',
                        $conta->nome,
                        $moeda($posicao['saldos'][$conta->id]),
                        $moeda($investido),
                        $moeda($posicao['saldos'][$conta->id] - $investido),
                    )) ?></p>
                <?php endif; ?>
            <?php endforeach; ?>
            <p class="abertura__nota">O valor aplicado é opcional: com ele, o que rendeu antes de 2027 fica separado do que vai render.</p>
            <?php
            $campos = '';
            foreach ($investimentos as $investimento) {
                $dela = '<fieldset class="abertura__pessoa"><legend class="abertura__subtitulo">' . h((string)$investimento->conta?->nome) . '</legend>';
                if ($investimento->parte_pessoa !== null) {
                    $dela .= '<p class="abertura__ajuda">' . h($investimento->parte_pessoa . '% desta aplicação é de ' . $investimento->pessoa?->nome . '.') . '</p>';
                }
                $dela .= $dinheiro(
                    "investimentos[{$investimento->id}][saldo]",
                    'Saldo em 31/12/2026',
                    $enviado('investimentos', $investimento->id, 'saldo'),
                    $posicao['investimentos'][$investimento->id] ?? 0,
                );
                $dela .= $jaEstavaNaConta(
                    "investimentos[{$investimento->id}][conta]",
                    $enviado('investimentos', $investimento->id, 'conta'),
                    (string)($posicao['separado'][$investimento->id] ?? (isset($posicao['investimentos'][$investimento->id]) ? AberturaForm::FORA : '')),
                );
                $dela .= $dinheiro(
                    "investimentos[{$investimento->id}][aplicado]",
                    'Quanto você aplicou (opcional)',
                    $enviado('investimentos', $investimento->id, 'aplicado'),
                    (int)$investimento->aplicado_inicial_centavos,
                );
                $campos .= $itemDoPasso($dela . '</fieldset>', $investimento->id, (string)$investimento->conta?->nome);
            }
            if ($adicionar !== null) {
                $novo = $camposDoNovo('campos_investimento', $adicionar['campos']);
                if ($adicionar['corrigindo'] === null) {
                    $novo .= $dinheiro('novo_saldo', 'Saldo em 31/12/2026', $enviado('novo_saldo'), 0);
                    $novo .= $jaEstavaNaConta('novo_conta', $enviado('novo_conta'), '');
                }
                $campos .= $blocoDeAdicionar($investimentos === [] ? 'Adicionar um investimento' : 'Adicionar outro investimento', $novo, false);
            }
            ?>
            <?= $travada ? '' : $formulario($campos) ?>

        <?php elseif ($passo === 6) : ?>
            <p class="abertura__texto">Conta fixa não é conta de banco: é o que se repete todo mês, como aluguel, luz, internet e assinaturas. Elas aparecem no checklist do Início para você conferir o que falta pagar. Não mudam o patrimônio.</p>
            <?php
            $campos = '';
            foreach ($recorrencias as $recorrencia) {
                $tipo = TipoRecorrencia::from((string)$recorrencia->get('tipo'));
                $linha = $this->element('linha', [
                    'titulo' => (string)$recorrencia->get('nome'),
                    'descricao' => $tipo->rotulo() . ', todo dia ' . $recorrencia->get('dia_vencimento'),
                    'icone' => null,
                    'cor' => 'principal',
                    // Travada, a conta fixa continua corrigível pelo cadastro: não é valor de 31/12/2026.
                    'url' => $travada ? '/pessoal/contas-fixas/' . $recorrencia->id . '/editar?volta=' . $abertura . '/6' : null,
                    'tipo' => null,
                    'valor' => $tipo === TipoRecorrencia::Fatura ? 'Valor da fatura' : $moeda((int)$recorrencia->get('valor_centavos')),
                    'complemento' => null,
                    'atributos' => [],
                ]);
                $campos .= $travada ? $linha : $itemDoPasso($linha, $recorrencia->id, (string)$recorrencia->get('nome'));
            }
            if ($recorrencias === []) {
                $campos = '<p class="abertura__nota">Nenhuma conta fixa cadastrada ainda.</p>';
            } else {
                $campos = $this->element('secao', [
                    'id' => 'contas-fixas',
                    'titulo' => 'Contas fixas e assinaturas',
                    'descricao' => $cadastradas . ($cadastradas === 1 ? ' cadastrada' : ' cadastradas'),
                    'complemento' => null,
                    'conteudo' => $campos,
                ]);
            }
            if ($adicionar !== null) {
                $novo = $camposDoNovo('Financeiro.campos_conta_fixa', $adicionar['campos'] + ['enderecoDoTipo' => $abertura . '/6', 'ancora' => '#adicionar']);
                $campos .= $blocoDeAdicionar($recorrencias === [] ? 'Adicionar uma conta fixa' : 'Adicionar outra conta fixa', $novo, false);
            }
            ?>
            <?= $travada ? $campos : $formulario($campos) ?>

        <?php elseif ($passo === 7) : ?>
            <?php if ($travada) : ?>
                <p class="abertura__texto">Os tetos mudam a qualquer hora, sem reabrir a Abertura: <a href="<?= h($this->Url->build('/pessoal/orcamento/tetos')) ?>">Definir tetos, no Orçamento</a>.</p>
            <?php else : ?>
                <p class="abertura__texto">Um limite seu para a fatura do cartão e para cada categoria. É opcional: preencha só o que quer acompanhar. Se não quer agora, é só salvar e continuar.</p>
                <p class="abertura__nota">Teto não bloqueia nada nem muda o disponível: o Orçamento mostra quanto dele você já usou no mês. Dá para mudar lá quando quiser.</p>
                <?= $formulario('<div class="tetos">' . $this->element('campos_tetos', ['tetos' => $tetos]) . '</div>') ?>
            <?php endif; ?>

        <?php else : ?>
            <p class="abertura__texto">Confira o patrimônio inicial ao lado. Ao começar, a Abertura trava: os valores de 31/12/2026 só mudam se você reabrir.</p>
            <?php if ($paraGastar !== null) : ?>
                <section aria-labelledby="para-gastar-titulo">
                    <h3 class="abertura__subtitulo" id="para-gastar-titulo">Quanto você vai ter para gastar</h3>
                    <dl class="abertura__quadro">
                        <?php foreach ($paraGastar['contas'] as $conta) : ?>
                            <div><dt><?= h($conta['nome']) ?></dt><dd><?= h($moeda($conta['valor'])) ?></dd></div>
                        <?php endforeach; ?>
                        <?php if ($paraGastar['faturas'] !== 0) : ?>
                            <div><dt>Faturas do cartão</dt><dd><?= h($moeda(-$paraGastar['faturas'])) ?></dd></div>
                        <?php endif; ?>
                        <?php if ($paraGastar['outros'] !== 0) : ?>
                            <div><dt>Contas a pagar e dinheiro para guardar este mês</dt><dd><?= h($moeda(-$paraGastar['outros'])) ?></dd></div>
                        <?php endif; ?>
                        <div class="abertura__total"><dt>Disponível para gastar</dt><dd><?= h($moeda($paraGastar['livre'])) ?></dd></div>
                    </dl>
                    <p class="abertura__nota">Tem reserva no meio desse dinheiro? Cadastre no <a href="<?= h($this->Url->build($abertura . '/5')) ?>">passo 5</a> e diga em qual conta ela está: ela sai do disponível.</p>
                </section>
            <?php endif; ?>
            <?php if ($avisos !== []) : ?>
                <h3 class="abertura__subtitulo">Ficou em branco</h3>
                <ul class="abertura__conferir">
                    <?php foreach ($avisos as $aviso) : ?>
                        <li class="abertura__aviso"><?= h($aviso) ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="abertura__nota">Se estava zerado mesmo, pode começar.</p>
            <?php else : ?>
                <p class="abertura__texto">Nada ficou em branco.</p>
            <?php endif; ?>
            <?php if (!$travada) : ?>
                <div class="abertura__acoes">
                    <?= $botao(['texto' => 'Continuar depois', 'variacao' => 'secundario', 'url' => '/pessoal']) ?>
                    <?= $botao(['texto' => 'Começar a usar', 'icone' => 'flag', 'atributos' => [
                        'aria-haspopup' => 'dialog',
                        'x-data' => 'modal',
                        'data-modal' => 'confirmar-comeco',
                        'x-on:click' => 'abrir',
                    ]]) ?>
                </div>
                <?php
                $confirmar = '<p class="modal__texto">Patrimônio inicial de ' . h($moeda($posicao['patrimonio'])) . '. Depois de começar, os valores de 31/12/2026 só mudam se você reabrir a Abertura.</p>'
                    . $this->Form->create(null, ['url' => $abertura . '/8', 'class' => 'modal__acoes'])
                    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus']])
                    . $botao(['texto' => 'Começar', 'tipo' => 'submit'])
                    . $this->Form->end();
                ?>
                <?= $this->element('modal', ['id' => 'confirmar-comeco', 'titulo' => 'Começar a usar?', 'conteudo' => $confirmar, 'vidro' => false]) ?>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <div class="abertura__lado">
        <section class="abertura__painel" aria-labelledby="patrimonio-titulo">
            <h2 class="abertura__titulo" id="patrimonio-titulo">Patrimônio inicial</h2>
            <p class="abertura__patrimonio"><?= h($moeda($posicao['patrimonio'])) ?></p>
            <dl class="abertura__quadro">
                <div><dt><?= $posicao['investidoDaConta'] === [] ? 'Contas' : 'Contas, sem o investido' ?></dt><dd><?= h($moeda($posicao['totalContas'])) ?></dd></div>
                <?php if ($posicao['totalTerceiros'] > 0) : ?>
                    <div><dt>De terceiros</dt><dd><?= h($moeda(-$posicao['totalTerceiros'])) ?></dd></div>
                <?php endif; ?>
                <div><dt>Investimentos</dt><dd><?= h($moeda($posicao['totalInvestimentos'])) ?></dd></div>
                <div><dt>Cartões</dt><dd><?= h($moeda(-$posicao['totalCartoes'])) ?></dd></div>
            </dl>
            <p class="abertura__nota">Muda a cada passo. Cartões contam as faturas e as parcelas que faltam.</p>
        </section>

        <section class="abertura__painel" aria-labelledby="passos-titulo">
            <h2 class="abertura__titulo" id="passos-titulo">Passos</h2>
            <ol class="passos">
                <?php foreach ($passos as $numero => $item) :
                    $estado = $numero === $passo ? 'atual' : ($numero < $feito || $travada ? 'feito' : 'aberto');
                    ?>
                    <li class="passos__item passos__item--<?= $estado ?>"<?= $numero === $passo ? ' aria-current="step"' : '' ?>>
                        <span class="passos__marca" aria-hidden="true">
                            <?= $estado === 'feito' ? $this->element('icone', ['nome' => 'check', 'preenchido' => false]) : $numero ?>
                        </span>
                        <span class="passos__texto">
                            <a class="passos__titulo" href="<?= h($this->Url->build($abertura . '/' . $numero)) ?>"><?= h($item['titulo']) ?></a>
                            <span class="passos__descricao"><?= h($item['descricao']) ?></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>
</div>
