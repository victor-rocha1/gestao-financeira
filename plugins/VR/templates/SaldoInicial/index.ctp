<?php
/**
 * Saldo inicial da empresa (HU-33 F1; Figma: Co-vr-saldo-inicial e Ce-vr-saldo-inicial): o saldo da
 * conta em 31/12/2026 e o separado para impostos; ao lado, como a empresa começa. `corrigindo`:
 * depois de começar, só o saldo.
 *
 * @var \App\View\AppView $this
 * @var array{saldo: string, impostos: string} $textos O que foi enviado.
 * @var array<string, string> $erros Pelo nome do campo.
 * @var int $saldo Centavos (zero até enviar).
 * @var int $impostos Centavos (zero até enviar).
 * @var bool $corrigindo
 * @var string $empresa Nome da empresa (config/identidade.php).
 */
use App\Apoio\Formatador;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$campo = function (string $nome, string $rotulo, ?string $ajuda = null) use ($textos, $erros): string {
    $id = 'campo-' . $nome;
    $erro = $erros[$nome] ?? null;
    $descricao = trim(($ajuda ? $id . '-ajuda ' : '') . ($erro ? $id . '-erro' : ''));
    $html = '<div class="campo' . ($erro ? ' campo--erro' : '') . '">'
        . '<label class="campo__rotulo" for="' . h($id) . '">' . h($rotulo) . '</label>'
        . '<input type="text" id="' . h($id) . '" name="' . h($nome) . '" inputmode="decimal" autocomplete="off" placeholder="0,00"'
        . ' value="' . h($textos[$nome]) . '" x-on:input="mascararValor"'
        . ($erro ? ' aria-invalid="true"' : '') . ($descricao !== '' ? ' aria-describedby="' . h($descricao) . '"' : '') . '>';
    if ($ajuda) {
        $html .= '<p class="abertura__ajuda" id="' . h($id) . '-ajuda">' . h($ajuda) . '</p>';
    }
    if ($erro) {
        $html .= '<p class="campo__erro" id="' . h($id) . '-erro">' . h($erro) . '</p>';
    }

    return $html . '</div>';
};
$livre = max(0, $saldo - $impostos);
?>
<div class="abertura">
    <section class="abertura__painel" aria-labelledby="saldo-titulo">
        <h2 class="abertura__titulo" id="saldo-titulo"><?= $corrigindo ? 'Saldo em 31 de dezembro de 2026' : 'Com quanto a empresa começa?' ?></h2>
        <p class="abertura__texto"><?= $corrigindo
            ? 'O saldo de hoje muda pela diferença: tudo o que foi lançado depois continua valendo.'
            : 'Use o saldo de 31 de dezembro de 2026. Se a conta ainda não existia, deixe zero.' ?></p>
        <?= $this->Form->create(null, ['url' => $corrigindo ? '/vr/saldo-inicial/corrigir' : '/vr/saldo-inicial', 'class' => 'abertura__formulario', 'novalidate' => true, 'x-data' => 'abertura']) ?>
            <?= $campo('saldo', 'Saldo na conta da ' . $empresa) ?>
            <?php if (!$corrigindo) : ?>
            <?= $campo('impostos', 'Quanto disso já está separado para impostos?', 'Pode ser zero. Não pode passar do saldo.') ?>
            <div class="aviso aviso--info saldo-inicial__aviso">
                <p class="abertura__subtitulo">Não conta como receita</p>
                <p class="abertura__ajuda">É só o ponto de partida. Janeiro começa com entrada zero.</p>
            </div>
            <?php endif; ?>
            <div class="abertura__acoes">
                <?= $this->element('botao', ['texto' => $corrigindo ? 'Salvar' : 'Começar', 'tipo' => 'submit', 'variacao' => 'principal', 'icone' => null, 'imagem' => null, 'url' => null, 'desativado' => false, 'carregando' => false, 'atributos' => []]) ?>
            </div>
        <?= $this->Form->end() ?>
    </section>

    <?php if (!$corrigindo) : ?>
    <div class="abertura__lado">
        <section class="abertura__painel" aria-labelledby="como-titulo">
            <h2 class="abertura__titulo" id="como-titulo">Como a <?= h($empresa) ?> começa</h2>
            <p class="abertura__patrimonio saldo-inicial__livre"><?= h($moeda($livre)) ?></p>
            <p class="abertura__ajuda">Livre no caixa da empresa</p>
            <?= $this->element('Financeiro.barra_dividida', ['partes' => [
                ['valor' => $livre, 'cor' => 'principal'],
                ['valor' => $impostos, 'cor' => 'reservas'],
            ]]) ?>
            <dl class="abertura__quadro">
                <div><dt>Na conta</dt><dd><?= h($moeda($saldo)) ?></dd></div>
                <div><dt>Separado para impostos</dt><dd><?= h(($impostos > 0 ? '− ' : '') . $moeda($impostos)) ?></dd></div>
            </dl>
        </section>
    </div>
    <?php endif; ?>
</div>
