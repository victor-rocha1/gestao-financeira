<?php
/**
 * Relatório do mês (HU-29; Figma: Co-relatórios e Ce-relatórios).
 *
 * Computador: à esquerda (620), "Sobrou dinheiro?" com o gráfico de janeiro até o mês e
 * "Como paguei?"; à direita (486), "Para onde foi o dinheiro?", cada categoria com o mês
 * anterior embaixo e o medidor na cor dela, na escala da maior. Celular: uma coluna. O ajuste
 * de saldo fica numa nota à parte. O select de mês não está no Figma: serve para os meses que
 * passaram.
 *
 * @var \App\View\AppView $this
 * @var string $enderecoDoPerfil /pessoal ou /vr.
 * @var array{sobrou: string, foi: string, deOndeVeio: bool} $blocos Títulos dos blocos (HU-33 F7).
 * @var list<array{nome: string, valor: int}> $entradas "De onde veio o dinheiro?", quando o perfil mostra.
 * @var array<string, mixed> $relatorio Relatorio::doMes()
 * @var array<string, string> $meses Os meses para escolher ("2027-05" => "Maio de 2027").
 * @var string $mes O mês aberto (AAAA-MM).
 * @var \Financeiro\Service\ListaDeCategorias $lista Para a cor de cada categoria.
 */
use App\Apoio\Formatador;
use Financeiro\Service\Relatorio;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$nomeDoMes = Formatador::nomeDoMes($relatorio['mes']);
$bloco = fn(string $id, string $titulo, string $conteudo): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => null,
    'descricao' => null,
]);
$legenda = '<ul class="legenda">'
    . '<li><i class="legenda__cor legenda__cor--receita" aria-hidden="true"></i>Receitas</li>'
    . '<li><i class="legenda__cor legenda__cor--despesa" aria-hidden="true"></i>Despesas</li></ul>';
?>
<div class="relatorio" x-data="filtros">
    <?= $this->element('Financeiro.abas_relatorios', ['mes' => $relatorio['mes'], 'noAno' => false]) ?>
    <?= $this->Form->create(null, ['type' => 'get', 'url' => $enderecoDoPerfil . '/relatorios', 'class' => 'filtros extrato__filtros', 'x-on:change' => 'enviar']) ?>
        <?= $this->Form->control('mes', ['type' => 'select', 'label' => 'Mês', 'options' => $meses, 'value' => $mes, 'required' => false]) ?>
        <button type="submit" class="botao botao--secundario filtros__enviar">Ver mês</button>
    <?= $this->Form->end() ?>

    <?php if ($relatorio['vazio']) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhuma movimentação em ' . $nomeDoMes,
            'texto' => 'Quando houver receitas ou gastos neste mês, o relatório aparece aqui.',
            'acao' => null,
        ]) ?>
    <?php else : ?>
        <?php
        $sobrou = $legenda . $this->element('Financeiro.grafico_colunas', [
            'meses' => array_map(fn(array $item): array => [
                'rotulo' => mb_substr(Formatador::nomeDoMes($item['mes']), 0, 3),
                'receitas' => $item['receitas'],
                'despesas' => $item['despesas'],
            ], $relatorio['meses']),
            'descricao' => 'Receitas e despesas de ' . $relatorio['mes']->year,
        ]);
        if ($relatorio['frase'] !== '') {
            $sobrou .= '<p class="relatorio__frase">' . h($relatorio['frase']) . '</p>'
                . '<p class="relatorio__ajuste">' . h(Relatorio::explicacao($relatorio['fora'])) . '</p>';
        }
        if ($relatorio['ajuste'] !== 0) {
            $sobrou .= '<p class="relatorio__ajuste">' . h('Ajuste de saldo: ' . $moeda($relatorio['ajuste']) . '. Não conta como receita nem despesa.') . '</p>';
        }

        $pagamento = $relatorio['pagamento'];
        if ($relatorio['despesas'] === 0) {
            $paguei = '<p class="relatorio__frase">' . h("Nenhum gasto em $nomeDoMes.") . '</p>';
        } else {
            $partes = [['valor' => $pagamento['conta'], 'cor' => 'principal']];
            $itens = [['rotulo' => 'Direto da conta', 'valor' => $moeda($pagamento['conta'])]];
            foreach ($pagamento['cartoes'] as $cartao) {
                $partes[] = ['valor' => $cartao['valor'], 'cor' => $cartao['cor']];
                $itens[] = ['rotulo' => 'Crédito no ' . $cartao['nome'], 'valor' => $moeda($cartao['valor'])];
            }
            $paguei = '<div class="relatorio__barra">' . $this->element('Financeiro.barra_dividida', ['partes' => $partes]) . '</div>'
                . $this->element('resumo', ['itens' => $itens]);
        }

        $foi = '';
        $anterior = $relatorio['anterior'] === null ? null : mb_convert_case(Formatador::nomeDoMes($relatorio['anterior']), MB_CASE_TITLE);
        foreach ($relatorio['categorias'] as $item) {
            $categoria = $item['categoria'];
            $url = $enderecoDoPerfil . '/movimentacoes?' . http_build_query(['categoria' => $categoria->id, 'periodo' => $mes]);
            $foi .= '<a class="relatorio__categoria" href="' . h($url) . '">'
                . '<span class="relatorio__cabeca"><span>' . h($categoria->nome) . '</span> <strong>' . h($moeda($item['valor'])) . '</strong></span>'
                . $this->element('Financeiro.medidor', ['valor' => $item['valor'], 'total' => $relatorio['maior'], 'cor' => $lista->aparencia($categoria)['cor'], 'tamanho' => 'normal'])
                . ($anterior === null ? '' : '<span class="relatorio__anterior">' . h("$anterior: " . $moeda($item['anterior'])) . '</span>') . '</a>';
        }
        if ($foi === '') {
            $foi = '<p class="relatorio__frase">' . h("Nenhum gasto em $nomeDoMes.") . '</p>';
        }
        ?>
        <div class="relatorio__colunas">
            <div class="relatorio__coluna">
                <?= $bloco('sobrou', $blocos['sobrou'], '<div class="relatorio__corpo">' . $sobrou . '</div>') ?>
                <?php if ($blocos['deOndeVeio']) : ?>
                    <?php
                    $veio = $entradas === []
                        ? '<p class="relatorio__frase">' . h("Nenhuma entrada em $nomeDoMes.") . '</p>'
                        : $this->element('resumo', ['itens' => array_map(fn(array $item): array => ['rotulo' => $item['nome'], 'valor' => $moeda($item['valor'])], $entradas)]);
                    ?>
                    <?= $bloco('de-onde-veio', 'De onde veio o dinheiro?', '<div class="relatorio__corpo">' . $veio . '</div>') ?>
                <?php else : ?>
                    <?= $bloco('como-paguei', "Como paguei os gastos de $nomeDoMes?", '<div class="relatorio__corpo">' . $paguei . '</div>') ?>
                <?php endif; ?>
            </div>
            <div class="relatorio__coluna">
                <?= $bloco('para-onde-foi', $blocos['foi'], '<div class="relatorio__categorias">' . $foi . '</div>') ?>
            </div>
        </div>
    <?php endif; ?>
</div>
