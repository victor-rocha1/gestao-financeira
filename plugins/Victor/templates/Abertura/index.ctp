<?php
/**
 * Abertura (HU-14; Figma: Co-abertura- e Ce-abertura-): o passo atual, o quadro do patrimônio
 * inicial e os 7 passos. No MVP 1 só abrem o 1 (Contas e saldos) e o 2 (Reservas e terceiros).
 *
 * @var \App\View\AppView $this
 * @var int $passo
 * @var array<string, mixed> $posicao PosicaoDeAbertura::ler()
 * @var list<\Financeiro\Model\Entity\Conta> $contas Bancos e carteiras.
 * @var list<\Financeiro\Model\Entity\Conta> $pessoas
 * @var array<string, string> $erros Pelo nome do campo.
 * @var array<string, mixed> $textos O que foi enviado, para mostrar de novo no erro.
 * @var callable $campo Centavos => texto do campo ("1.234,56", vazio se zero).
 */
use App\Apoio\Formatador;

$abertura = '/pessoal/abertura';
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$feito = $posicao['passo'];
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
    . $botao(['texto' => $passo === 1 ? 'Salvar e continuar' : 'Salvar', 'tipo' => 'submit'])
    . '</div>';

$passos = [
    1 => ['titulo' => 'Contas e saldos', 'descricao' => $feito > 1 ? $moeda($posicao['totalContas']) : 'A preencher'],
    2 => ['titulo' => 'Reservas e terceiros', 'descricao' => $feito > 2
        ? ($posicao['totalTerceiros'] > 0 ? $moeda($posicao['totalTerceiros']) . ' de terceiros' : 'Nada a separar')
        : 'A preencher'],
    3 => ['titulo' => 'Cartões', 'descricao' => 'Chega no MVP 2'],
    4 => ['titulo' => 'Parcelas em andamento', 'descricao' => 'Chega no MVP 2'],
    5 => ['titulo' => 'Investimentos', 'descricao' => 'Chega no MVP 2'],
    6 => ['titulo' => 'Contas fixas', 'descricao' => 'Chega no MVP 2'],
    7 => ['titulo' => 'Conferir e começar', 'descricao' => 'Depois'],
];
$enviado = fn(string $grupo, int ...$chaves): string => (string)array_reduce(
    $chaves,
    fn($nivel, int $chave) => is_array($nivel) ? ($nivel[$chave] ?? '') : '',
    $textos[$grupo] ?? [],
);
?>
<div class="abertura">
    <section class="abertura__painel abertura__passo" aria-labelledby="passo-titulo">
        <?php if ($passo === 1) : ?>
            <h2 class="abertura__titulo" id="passo-titulo">Passo 1 de 7: contas e saldos</h2>
            <p class="abertura__texto">Informe quanto cada conta tinha no fim de 31 de dezembro de 2026, como o banco mostra, contando o dinheiro de outras pessoas guardado nela. Entra como saldo inicial, não como receita.</p>
            <?php if ($contas === []) : ?>
                <?= $this->element('estado_vazio', [
                    'titulo' => 'Cadastre suas contas antes.',
                    'texto' => 'Os bancos e a carteira aparecem aqui para receber o saldo.',
                    'acao' => $botao(['texto' => 'Cadastrar conta', 'icone' => 'plus', 'url' => '/pessoal/contas-bancarias/nova']),
                ]) ?>
            <?php else : ?>
                <?= $this->Form->create(null, ['url' => $abertura . '/1', 'class' => 'abertura__formulario', 'novalidate' => true, 'x-data' => 'abertura']) ?>
                    <?php foreach ($contas as $conta) : ?>
                        <?= $dinheiro("saldos[{$conta->id}]", $conta->nome, $enviado('saldos', $conta->id), $posicao['saldos'][$conta->id] ?? 0) ?>
                    <?php endforeach; ?>
                    <?= $acoes ?>
                <?= $this->Form->end() ?>
            <?php endif; ?>
        <?php else : ?>
            <h2 class="abertura__titulo" id="passo-titulo">Passo 2 de 7: reservas e terceiros</h2>
            <p class="abertura__texto">Do saldo de cada conta, quanto era de outra pessoa guardado com você. Sai do seu patrimônio e fica na conta dela. As reservas (dinheiro seu separado para um fim) você cria em Contas bancárias.</p>
            <?php
            $comSaldo = array_values(array_filter($contas, fn($conta): bool => ($posicao['saldos'][$conta->id] ?? 0) > 0));
            ?>
            <?= $this->Form->create(null, ['url' => $abertura . '/2', 'class' => 'abertura__formulario', 'novalidate' => true, 'x-data' => 'abertura']) ?>
                <?php if ($pessoas === []) : ?>
                    <p class="abertura__texto">Nenhuma pessoa cadastrada. Se você guarda dinheiro de alguém, cadastre a pessoa em <a href="<?= h($this->Url->build('/pessoal/contas-bancarias/nova')) ?>">Contas bancárias</a>. Se não, é só salvar.</p>
                <?php elseif ($comSaldo === []) : ?>
                    <p class="abertura__texto">Nenhuma conta com saldo. Informe os saldos no <a href="<?= h($this->Url->build($abertura . '/1')) ?>">passo 1</a> antes.</p>
                <?php else : ?>
                    <?php foreach ($pessoas as $pessoa) : ?>
                        <fieldset class="abertura__pessoa">
                            <legend class="abertura__subtitulo">De <?= h($pessoa->nome) ?></legend>
                            <?php foreach ($comSaldo as $conta) : ?>
                                <?= $dinheiro(
                                    "terceiros[{$pessoa->id}][{$conta->id}]",
                                    'Guardado em ' . $conta->nome,
                                    $enviado('terceiros', $pessoa->id, $conta->id),
                                    $posicao['terceiros'][$pessoa->id][$conta->id] ?? 0,
                                ) ?>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?= $acoes ?>
            <?= $this->Form->end() ?>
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
                <div><dt>Investimentos</dt><dd>Chega no MVP 2</dd></div>
                <div><dt>Cartões</dt><dd>Chega no MVP 2</dd></div>
            </dl>
            <p class="abertura__nota">Muda a cada passo. Investimentos e cartões chegam no MVP 2.</p>
        </section>

        <section class="abertura__painel" aria-labelledby="passos-titulo">
            <h2 class="abertura__titulo" id="passos-titulo">Passos</h2>
            <ol class="passos">
                <?php foreach ($passos as $numero => $item) :
                    $estado = $numero === $passo ? 'atual' : ($numero < $feito && $numero <= 2 ? 'feito' : 'aberto');
                    ?>
                    <li class="passos__item passos__item--<?= $estado ?>"<?= $numero === $passo ? ' aria-current="step"' : '' ?>>
                        <span class="passos__marca" aria-hidden="true">
                            <?= $estado === 'feito' ? $this->element('icone', ['nome' => 'check', 'preenchido' => false]) : $numero ?>
                        </span>
                        <span class="passos__texto">
                            <?php if ($numero <= 2) : ?>
                                <a class="passos__titulo" href="<?= h($this->Url->build($abertura . '/' . $numero)) ?>"><?= h($item['titulo']) ?></a>
                            <?php else : ?>
                                <span class="passos__titulo"><?= h($item['titulo']) ?></span>
                            <?php endif; ?>
                            <span class="passos__descricao"><?= h($item['descricao']) ?></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>
</div>
