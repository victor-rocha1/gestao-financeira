<?php
/**
 * Extrato de uma conta (HU-13; Figma: Co-extrato-bradesco e Ce-extrato-bradesco).
 *
 * Computador: entradas e retiradas à esquerda, cada bloco com o total no título; à direita, o
 * saldo e de quem ele é. Celular: uma coluna, o saldo primeiro. Tocar numa linha abre o detalhe
 * (HU-12). No protótipo o extrato fica na aba Bradesco de Cartões; aqui abre por Contas bancárias.
 * Todo valor vem do ListaDeMovimentacoes::extrato(): começo + entradas - retiradas = saldo.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $extrato ListaDeMovimentacoes::extrato()
 * @var array<string, mixed>|null $noBanco A conta no SaldosDasContas, quando há algo investido no banco dela.
 * @var array<string, string> $meses Os meses para escolher ("2027-05" => "Maio de 2027").
 * @var int $pessoas Quantas pessoas guardam dinheiro com você.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Enum\Banco;

/** @var \Financeiro\Model\Entity\Conta $conta */
$conta = $extrato['conta'];
$periodo = $extrato['periodo'];
$endereco = '/pessoal/contas-bancarias/' . $conta->id . '/extrato';
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$noMes = mb_strtolower($periodo['rotulo']);
$nomeDoMes = explode(' de ', $noMes)[0];

$this->start('acoes');
echo $this->element('botao', [
    'texto' => 'Registrar movimento',
    'variacao' => 'principal',
    'icone' => null,
    'imagem' => null,
    'tipo' => 'button',
    'url' => '/pessoal/contas-bancarias/movimentar',
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);
$this->end();

// Um bloco por sentido: o título leva o total; cada linha é o elemento da lista de Movimentações.
$bloco = function (string $id, string $nome, array $itens, int $total, string $nada) use ($moeda): string {
    $html = '<section class="secao extrato__bloco" aria-labelledby="' . $id . '-titulo">'
        . '<h2 class="secao__titulo" id="' . $id . '-titulo">' . h($nome . ', ' . $moeda($total)) . '</h2>'
        . '<div class="secao__corpo">';
    if ($itens === []) {
        $html .= '<p class="extrato__nada">' . h($nada) . '</p>';
    } else {
        $html .= '<ul class="movimentacoes__itens">';
        foreach ($itens as $item) {
            $html .= $this->element('Financeiro.movimentacao', ['item' => ['conta' => '', 'marca' => null] + $item, 'url' => '/pessoal/movimentacoes/' . $item['id']]);
        }
        $html .= '</ul>';
    }

    return $html . '</div></section>';
};

$atual = $periodo['proximo'] === null;
$nota = ($atual ? 'Saldo hoje.' : 'Saldo em ' . Formatador::formatarData((new Date($periodo['valor'] . '-01'))->lastOfMonth()) . '.')
    . ' Em 1º de ' . $nomeDoMes . ' eram ' . $moeda($extrato['saldoInicio']) . '.';

$partes = [];
$linhas = '';
foreach ($extrato['donos'] as $dono) {
    $ehSeu = $dono['nome'] === null;
    $partes[] = ['valor' => $dono['saldo'], 'cor' => $ehSeu ? Banco::cor($conta->banco) : 'mae'];
    $linhas .= $this->element('linha', [
        'titulo' => $ehSeu ? 'Seu' : ($pessoas === 1 ? 'Da sua mãe' : 'De ' . $dono['nome']),
        'descricao' => 'Entrou ' . $moeda($dono['entrou']) . ', saiu ' . $moeda($dono['saiu']),
        'icone' => null,
        'cor' => 'principal',
        'url' => null,
        'tipo' => null,
        'valor' => $moeda($dono['saldo']),
        'atributos' => [],
    ]);
}
?>
<div class="extrato" x-data="filtros">
    <?= $this->Form->create(null, ['type' => 'get', 'url' => $endereco, 'class' => 'filtros extrato__filtros', 'x-on:change' => 'enviar']) ?>
        <?= $this->Form->control('mes', [
            'type' => 'select',
            'label' => 'Mês',
            'options' => $meses,
            'value' => $periodo['valor'],
            'required' => false,
        ]) ?>
        <button type="submit" class="botao botao--secundario filtros__enviar">Ver mês</button>
    <?= $this->Form->end() ?>

    <div class="extrato__colunas">
        <div class="extrato__coluna extrato__coluna--lado">
            <?= $this->element('secao', [
                'id' => 'saldo',
                'titulo' => 'Saldo',
                'conteudo' => '<p class="extrato__saldo">' . h($moeda($extrato['saldoFim'])) . '</p>'
                    . '<p class="extrato__nota">' . h($nota) . '</p>',
                'complemento' => null,
                'descricao' => null,
            ]) ?>
            <?= $this->element('secao', [
                'id' => 'donos',
                'titulo' => 'De quem é o saldo',
                'conteudo' => $this->element('Financeiro.barra_dividida', ['partes' => $partes])
                    . '<div class="extrato__donos">' . $linhas . '</div>',
                'complemento' => null,
                'descricao' => null,
            ]) ?>
            <?php if ($noBanco !== null) : ?>
                <?php
                $soma = '';
                foreach (['Nesta conta' => $noBanco['saldo'], 'Investido' => $noBanco['noBanco'] - $noBanco['saldo'], 'Total no banco' => $noBanco['noBanco']] as $rotulo => $valor) {
                    $soma .= $this->element('linha', [
                        'titulo' => $rotulo,
                        'descricao' => null,
                        'icone' => null,
                        'cor' => 'principal',
                        'url' => null,
                        'tipo' => null,
                        'valor' => $moeda($valor),
                        'atributos' => [],
                    ]);
                }
                ?>
                <?= $this->element('secao', ['id' => 'no-banco', 'titulo' => 'Tudo neste banco', 'conteudo' => $soma, 'complemento' => null, 'descricao' => null]) ?>
            <?php endif; ?>
        </div>
        <div class="extrato__coluna extrato__coluna--principal">
            <?= $bloco('entradas', 'Entradas', $extrato['entradas'], $extrato['totalEntradas'], "Nenhuma entrada em $noMes.") ?>
            <?= $bloco('retiradas', 'Retiradas', $extrato['retiradas'], $extrato['totalRetiradas'], "Nenhuma retirada em $noMes.") ?>
        </div>
    </div>
</div>
