<?php
/**
 * O cartão (HU-17; Figma: Co-carta-o-inter e Ce-carta-o-inter). Computador: a arte, os dias e
 * o botão da fatura à esquerda; à direita o limite, as compras do mês por categoria e as
 * faturas do ano. Celular: uma coluna, nessa ordem.
 *
 * O protótipo mostra ainda quanto do orçamento as compras usaram: chega com o Orçamento.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Model\Entity\Cartao $cartao
 * @var \Cake\I18n\Date $mes O mês de hoje.
 * @var array{limite: int, fechadas: int, aberta: int, proximas: int, disponivel: int} $limite
 * @var \Cake\I18n\Date $aberta O mês da fatura que recebe as compras de hoje.
 * @var bool $paga A fatura do mês de hoje já foi paga.
 * @var array{total: int, categorias: list<array{nome: string, icone: string|null, cor: string, total: int}>} $compras
 * @var array<int, int> $ano Mês => total da fatura, de janeiro até a aberta.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Enum\Banco;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$nomeDoMes = Formatador::nomeDoMes($mes);
$endereco = '/pessoal/cartoes/' . $cartao->id;
$cor = Banco::cor($cartao->conta?->banco);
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

$this->start('acoes');
echo $botao(['texto' => 'Editar', 'variacao' => 'secundario', 'icone' => 'pencil-simple', 'url' => "$endereco/editar"]);
$this->end();

$categorias = '';
foreach ($compras['categorias'] as $categoria) {
    $categorias .= $this->element('linha', [
        'titulo' => $categoria['nome'],
        'descricao' => null,
        'icone' => $categoria['icone'] ?? 'tag',
        'cor' => $categoria['cor'],
        'url' => null,
        'tipo' => null,
        'valor' => $moeda($categoria['total']),
        'atributos' => [],
    ]);
}
if ($categorias === '') {
    $categorias = '<p class="extrato__nada">' . h("Nenhuma compra em $nomeDoMes.") . '</p>';
}

$barras = [];
foreach ($ano as $numero => $total) {
    $nome = Formatador::nomeDoMes(new Date(sprintf('%d-%02d-01', $mes->year, $numero)));
    $barras[] = ['rotulo' => mb_convert_case(mb_substr($nome, 0, 3), MB_CASE_TITLE), 'valor' => $total];
}
?>
<div class="cartao-detalhe">
    <div class="cartao-detalhe__lado">
        <section class="secao cartao-detalhe__cartao" aria-label="<?= h('Cartão ' . $cartao->conta?->nome) ?>">
            <?= $this->element('Financeiro.arte_cartao', ['banco' => $cartao->conta?->banco, 'marca' => $cartao->conta?->banco ?? (string)$cartao->conta?->nome, 'tamanho' => 'grande']) ?>
            <dl class="cartao-detalhe__dias">
                <div class="cartao-detalhe__dia"><dt>Fecha todo dia</dt> <dd><?= $cartao->dia_fechamento ?></dd></div>
                <div class="cartao-detalhe__dia"><dt>Vence todo dia</dt> <dd><?= $cartao->dia_vencimento ?></dd></div>
            </dl>
            <?= $botao(['texto' => "Ver fatura de $nomeDoMes", 'url' => "$endereco/faturas/" . $mes->format('Y-m')]) ?>
            <?php if (!$aberta->equals($mes)) : ?>
                <?= $botao(['texto' => 'Ver fatura aberta, de ' . Formatador::nomeDoMes($aberta), 'variacao' => 'secundario', 'url' => "$endereco/faturas/" . $aberta->format('Y-m')]) ?>
            <?php endif; ?>
        </section>
    </div>
    <div class="cartao-detalhe__principal">
        <?= $this->element('secao', [
            'id' => 'limite',
            'titulo' => 'Limite de ' . $moeda($limite['limite']),
            'conteudo' => $this->element('Financeiro.barra_dividida', ['partes' => [
                ['valor' => $limite['fechadas'], 'cor' => 'pendentes'],
                ['valor' => $limite['aberta'], 'cor' => $cor],
                ['valor' => $limite['proximas'], 'cor' => 'reservas'],
                ['valor' => max(0, $limite['disponivel']), 'cor' => 'vazia'],
            ]]) . $this->element('resumo', ['itens' => [
                ...($limite['fechadas'] > 0 ? [['rotulo' => 'Faturas fechadas, a pagar', 'valor' => $moeda($limite['fechadas'])]] : []),
                ['rotulo' => 'Fatura de ' . Formatador::nomeDoMes($aberta) . ', aberta', 'valor' => $moeda($limite['aberta'])],
                ['rotulo' => 'Próximas faturas', 'valor' => $moeda($limite['proximas'])],
                ['rotulo' => 'Disponível', 'valor' => $moeda($limite['disponivel'])],
            ]]),
            'complemento' => null,
            'descricao' => $paga ? "A fatura de $nomeDoMes, de " . $moeda($ano[$mes->month]) . ', já está paga e não ocupa mais o limite.' : null,
        ]) ?>
        <?= $this->element('secao', [
            'id' => 'categorias',
            'titulo' => "Compras de $nomeDoMes por categoria",
            'conteudo' => '<div class="cartao-detalhe__categorias">' . $categorias . '</div>',
            'complemento' => null,
            'descricao' => null,
        ]) ?>
        <?= $this->element('secao', [
            'id' => 'ano',
            'titulo' => 'Faturas de ' . $mes->year,
            'conteudo' => $this->element('Financeiro.grafico_barras', ['barras' => $barras, 'cor' => $cor]),
            'complemento' => null,
            'descricao' => null,
        ]) ?>
    </div>
</div>
