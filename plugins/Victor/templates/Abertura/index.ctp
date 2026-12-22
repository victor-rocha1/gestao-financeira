<?php
/**
 * Abertura (HU-14 e HU-32; Figma: Co-abertura- e Ce-abertura-): o passo atual, o quadro do
 * patrimônio inicial e os 7 passos. Travada, mostra o Reabrir no lugar dos campos.
 *
 * @var \App\View\AppView $this
 * @var int $passo
 * @var array<string, mixed> $posicao PosicaoDeAbertura::ler()
 * @var list<\Financeiro\Model\Entity\Conta> $contas Bancos e carteiras.
 * @var list<\Financeiro\Model\Entity\Conta> $pessoas
 * @var list<array{cartao: \Financeiro\Model\Entity\Cartao, fechada: \Cake\I18n\Date|null, aberta: \Cake\I18n\Date}> $cartoes
 * @var list<\Financeiro\Model\Entity\Investimento> $investimentos
 * @var array<string, array<int, string>> $categorias De gasto, pela principal.
 * @var \Financeiro\Form\CompraDaAberturaForm $compra
 * @var string $chave A chave do envio da compra parcelada.
 * @var list<\Financeiro\Model\Entity\Recorrencia> $recorrencias Contas fixas e assinaturas em vigor.
 * @var array<string, string> $erros Pelo nome do campo.
 * @var array<string, mixed> $textos O que foi enviado, para mostrar de novo no erro.
 * @var callable $campo Centavos => texto do campo ("1.234,56", vazio se zero).
 */
use App\Apoio\Formatador;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Service\CicloDoCartao;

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
$acoes = '<div class="abertura__acoes">'
    . $botao(['texto' => 'Continuar depois', 'variacao' => 'secundario', 'tipo' => 'submit', 'atributos' => ['name' => 'depois', 'value' => '1']])
    . $botao(['texto' => 'Salvar e continuar', 'tipo' => 'submit'])
    . '</div>';
// O formulário do passo: só seguir (4 e 6) ou com os campos.
$formulario = fn(string $campos = ''): string => $this->Form->create(null, [
    'url' => $abertura . '/' . $passo,
    'class' => 'abertura__formulario',
    'novalidate' => true,
    'x-data' => 'abertura',
]) . $campos . $acoes . $this->Form->end();
$enviado = fn(string $grupo, int|string ...$chaves): string => (string)array_reduce(
    $chaves,
    fn($nivel, int|string $chave) => is_array($nivel) ? ($nivel[$chave] ?? '') : '',
    $textos[$grupo] ?? [],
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

// O que ficou em branco, para conferir no passo 7.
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
    2 => ['titulo' => 'Reservas e terceiros', 'descricao' => $feito > 2
        ? ($posicao['totalTerceiros'] > 0 ? $moeda($posicao['totalTerceiros']) . ' de terceiros' : 'Nada a separar')
        : 'A preencher'],
    3 => ['titulo' => 'Cartões', 'descricao' => $feito > 3 ? ($semFatura > 0 ? $moeda($semFatura) . ' em faturas' : 'Sem fatura') : 'A preencher'],
    4 => ['titulo' => 'Parcelas em andamento', 'descricao' => $feito > 4
        ? ($parceladas > 0 ? $parceladas . ($parceladas === 1 ? ' compra, ' : ' compras, ') . $moeda($posicao['totalParcelas']) : 'Nenhuma')
        : 'A preencher'],
    5 => ['titulo' => 'Investimentos', 'descricao' => $feito > 5 ? ($investimentos !== [] ? $moeda($posicao['totalInvestimentos']) : 'Nenhum') : 'A preencher'],
    6 => ['titulo' => 'Contas fixas', 'descricao' => $feito > 6 ? ($cadastradas > 0 ? $cadastradas . ($cadastradas === 1 ? ' cadastrada' : ' cadastradas') : 'Nenhuma') : 'A preencher'],
    7 => ['titulo' => 'Conferir e começar', 'descricao' => $travada ? 'Concluída' : 'A conferir'],
];
$titulos = [
    1 => 'contas e saldos',
    2 => 'reservas e terceiros',
    3 => 'cartões',
    4 => 'parcelas em andamento',
    5 => 'investimentos',
    6 => 'contas fixas',
    7 => 'conferir e começar',
];
?>
<div class="abertura">
    <section class="abertura__painel abertura__passo" aria-labelledby="passo-titulo">
        <h2 class="abertura__titulo" id="passo-titulo">Passo <?= $passo ?> de 7: <?= h($titulos[$passo]) ?></h2>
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
            $confirmar = '<p class="modal__texto">Os valores de 31/12/2026 voltam a mudar. A reabertura fica no histórico; ao terminar, comece de novo no passo 7.</p>'
                . $this->Form->create(null, ['url' => $abertura . '/reabrir', 'class' => 'modal__acoes'])
                . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus']])
                . $botao(['texto' => 'Reabrir', 'tipo' => 'submit'])
                . $this->Form->end();
            ?>
            <?= $this->element('modal', ['id' => 'confirmar-reabrir', 'titulo' => 'Reabrir a Abertura?', 'conteudo' => $confirmar, 'vidro' => false]) ?>
        <?php endif; ?>

        <?php if ($passo === 1) : ?>
            <p class="abertura__texto">Informe quanto cada conta tinha no fim de 31 de dezembro de 2026, como o banco mostra, contando o dinheiro de outras pessoas guardado nela. Entra como saldo inicial, não como receita.</p>
            <?php if ($contas === []) : ?>
                <?= $vazio('Cadastre suas contas antes.', 'Os bancos e a carteira aparecem aqui para receber o saldo.', 'Cadastrar conta', '/pessoal/contas-bancarias/nova') ?>
            <?php elseif (!$travada) : ?>
                <?php
                $campos = '';
                foreach ($contas as $conta) {
                    $campos .= $dinheiro("saldos[{$conta->id}]", $conta->nome, $enviado('saldos', $conta->id), $posicao['saldos'][$conta->id] ?? 0);
                }
                ?>
                <?= $formulario($campos) ?>
            <?php endif; ?>

        <?php elseif ($passo === 2) : ?>
            <p class="abertura__texto">Do saldo de cada conta, quanto era de outra pessoa guardado com você. Sai do seu patrimônio e fica na conta dela. As reservas (dinheiro seu separado para um fim) você cria em Contas bancárias.</p>
            <?php
            $comSaldo = array_values(array_filter($contas, fn($conta): bool => ($posicao['saldos'][$conta->id] ?? 0) > 0));
            $campos = '';
            if ($pessoas === []) {
                $campos = '<p class="abertura__texto">Nenhuma pessoa cadastrada. Se você guarda dinheiro de alguém, cadastre a pessoa em <a href="'
                    . h($this->Url->build('/pessoal/contas-bancarias/nova')) . '">Contas bancárias</a>. Se não, é só salvar.</p>';
            } elseif ($comSaldo === []) {
                $campos = '<p class="abertura__texto">Nenhuma conta com saldo. Informe os saldos no <a href="'
                    . h($this->Url->build($abertura . '/1')) . '">passo 1</a> antes.</p>';
            } else {
                foreach ($pessoas as $pessoa) {
                    $campos .= '<fieldset class="abertura__pessoa"><legend class="abertura__subtitulo">De ' . h($pessoa->nome) . '</legend>';
                    foreach ($comSaldo as $conta) {
                        $campos .= $dinheiro(
                            "terceiros[{$pessoa->id}][{$conta->id}]",
                            'Guardado em ' . $conta->nome,
                            $enviado('terceiros', $pessoa->id, $conta->id),
                            $posicao['terceiros'][$pessoa->id][$conta->id] ?? 0,
                        );
                    }
                    $campos .= '</fieldset>';
                }
            }
            ?>
            <?= $travada ? '' : $formulario($campos) ?>

        <?php elseif ($passo === 3) : ?>
            <p class="abertura__texto">Quanto cada cartão devia em 31/12/2026, sem as parcelas que ainda vão cair (essas entram no passo 4). A fatura fechada é a que já fechou e vence em janeiro; a aberta é a que recebeu as compras depois do último fechamento.</p>
            <?php if ($cartoes === []) : ?>
                <?= $vazio('Nenhum cartão cadastrado.', 'Se você tem cartão de crédito, cadastre antes. Se não, é só continuar.', 'Cadastrar cartão', '/pessoal/cartoes/novo') ?>
            <?php endif; ?>
            <?php
            $campos = '';
            foreach ($cartoes as $item) {
                $cartao = $item['cartao'];
                $ciclo = new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento);
                $campos .= '<fieldset class="abertura__pessoa"><legend class="abertura__subtitulo">' . h($nomeDoCartao[$cartao->id]) . '</legend>';
                if ($item['fechada'] !== null) {
                    $campos .= $dinheiro(
                        "cartoes[{$cartao->id}][fechada]",
                        'Fatura fechada, vence ' . $data($ciclo->vencimento($item['fechada'])),
                        $enviado('cartoes', $cartao->id, 'fechada'),
                        $posicao['cartoes'][$cartao->id]['fechada'] ?? 0,
                    );
                }
                $campos .= $dinheiro(
                    "cartoes[{$cartao->id}][aberta]",
                    'Fatura aberta, fecha ' . $data($ciclo->fechamento($item['aberta'])),
                    $enviado('cartoes', $cartao->id, 'aberta'),
                    $posicao['cartoes'][$cartao->id]['aberta'] ?? 0,
                );
                $campos .= '</fieldset>';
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
                <?= $vazio('Nenhum cartão cadastrado.', 'As compras parceladas ficam num cartão. Sem cartão, é só continuar.', 'Cadastrar cartão', '/pessoal/cartoes/novo') ?>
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
            <p class="abertura__texto">O saldo de cada aplicação em 31/12/2026, como o banco mostra. O valor aplicado é opcional: com ele, o que rendeu antes de 2027 fica separado do que vai render.</p>
            <?php if ($investimentos === []) : ?>
                <?= $vazio('Nenhum investimento cadastrado.', 'Cadastre a reserva e as outras aplicações antes. Sem investimento, é só continuar.', 'Cadastrar investimento', '/pessoal/investimentos/novo') ?>
            <?php endif; ?>
            <?php
            $campos = '';
            foreach ($investimentos as $investimento) {
                $campos .= '<fieldset class="abertura__pessoa"><legend class="abertura__subtitulo">' . h((string)$investimento->conta?->nome) . '</legend>';
                if ($investimento->parte_pessoa !== null) {
                    $campos .= '<p class="abertura__ajuda">' . h($investimento->parte_pessoa . '% desta aplicação é de ' . $investimento->pessoa?->nome . '.') . '</p>';
                }
                $campos .= $dinheiro(
                    "investimentos[{$investimento->id}][saldo]",
                    'Saldo em 31/12/2026',
                    $enviado('investimentos', $investimento->id, 'saldo'),
                    $posicao['investimentos'][$investimento->id] ?? 0,
                );
                $campos .= $dinheiro(
                    "investimentos[{$investimento->id}][aplicado]",
                    'Quanto você aplicou (opcional)',
                    $enviado('investimentos', $investimento->id, 'aplicado'),
                    (int)$investimento->aplicado_inicial_centavos,
                );
                $marcado = $textos === []
                    ? (bool)$investimento->conta?->entra_no_livre
                    : $enviado('investimentos', $investimento->id, 'livre') === '1';
                $nome = "investimentos[{$investimento->id}][livre]";
                $campos .= '<input type="hidden" name="' . h($nome) . '" value="0">'
                    . '<label class="abertura__opcao"><input type="checkbox" name="' . h($nome) . '" value="1"' . ($marcado ? ' checked' : '') . '>'
                    . '<span>Disponível para o dinheiro livre (posso resgatar se precisar)</span></label>';
                $campos .= '</fieldset>';
            }
            ?>
            <?= $travada ? '' : $formulario($campos) ?>

        <?php elseif ($passo === 6) : ?>
            <p class="abertura__texto">As contas que se repetem todo mês, como aluguel, luz e assinaturas, se cadastram em Contas fixas e aparecem no checklist do Início. Não mudam o patrimônio.</p>
            <?php if ($recorrencias === []) : ?>
                <p class="abertura__texto">Nenhuma conta fixa cadastrada ainda.</p>
            <?php else : ?>
                <?php
                $lista = '';
                foreach ($recorrencias as $recorrencia) {
                    $tipo = TipoRecorrencia::from((string)$recorrencia->get('tipo'));
                    $lista .= $this->element('linha', [
                        'titulo' => (string)$recorrencia->get('nome'),
                        'descricao' => $tipo->rotulo() . ', todo dia ' . $recorrencia->get('dia_vencimento'),
                        'icone' => null,
                        'cor' => 'principal',
                        'url' => '/pessoal/contas-fixas/' . $recorrencia->id . '/editar',
                        'tipo' => null,
                        'valor' => $tipo === TipoRecorrencia::Fatura ? 'Valor da fatura' : $moeda((int)$recorrencia->get('valor_centavos')),
                        'complemento' => null,
                        'atributos' => [],
                    ]);
                }
                ?>
                <?= $this->element('secao', [
                    'id' => 'contas-fixas',
                    'titulo' => 'Contas fixas e assinaturas',
                    'descricao' => $cadastradas . ($cadastradas === 1 ? ' cadastrada' : ' cadastradas'),
                    'complemento' => null,
                    'conteudo' => $lista,
                ]) ?>
            <?php endif; ?>
            <div class="abertura__acoes">
                <?= $botao(['texto' => 'Cadastrar conta fixa', 'icone' => 'plus', 'variacao' => 'secundario', 'url' => '/pessoal/contas-fixas/nova']) ?>
            </div>
            <?= $travada ? '' : $formulario() ?>

        <?php else : ?>
            <p class="abertura__texto">Confira o patrimônio inicial ao lado. Ao começar, a Abertura trava: os valores de 31/12/2026 só mudam se você reabrir.</p>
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
                    . $this->Form->create(null, ['url' => $abertura . '/7', 'class' => 'modal__acoes'])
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
                <div><dt>Contas</dt><dd><?= h($moeda($posicao['totalContas'])) ?></dd></div>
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
