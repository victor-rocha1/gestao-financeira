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
// Negativo no investimento: resgatou mais do que aplicou.
$nomeDoMes = Formatador::nomeDoMes($relatorio['mes']);
?>
<div class="relatorio" x-data="filtros">
    <?= $this->element('Financeiro.navegacao/abas_periodo', [
        'enderecoDoMes' => $enderecoDoPerfil . '/relatorios',
        'enderecoDoAno' => $enderecoDoPerfil . '/relatorios/ano',
        'mes' => $relatorio['mes'],
        'noAno' => false,
        'opcoes' => $meses,
    ]) ?>

    <?php if ($relatorio['vazio']) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhuma movimentação em ' . $nomeDoMes,
            'texto' => 'Quando houver receitas ou gastos neste mês, o relatório aparece aqui.',
            'acao' => null,
        ]) ?>
    <?php else : ?>
        <?php
        $sobrou = $this->element('Financeiro.graficos/grafico_colunas', [
            'meses' => array_map(fn(array $item): array => [
                'rotulo' => mb_substr(Formatador::nomeDoMes($item['mes']), 0, 3),
            ] + $item, $relatorio['meses']),
            'descricao' => 'Receitas, despesas e investimentos de ' . $relatorio['mes']->year,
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
            $itens = [['rotulo' => 'Direto da conta', 'valor' => $moeda($pagamento['conta']), 'chave' => 'principal']];
            foreach ($pagamento['cartoes'] as $cartao) {
                $partes[] = ['valor' => $cartao['valor'], 'cor' => $cartao['cor']];
                $itens[] = ['rotulo' => 'Crédito no ' . $cartao['nome'], 'valor' => $moeda($cartao['valor']), 'chave' => $cartao['cor']];
            }
            $paguei = '<div class="relatorio__barra">' . $this->element('Financeiro.graficos/barra_dividida', ['partes' => $partes]) . '</div>'
                . $this->element('resumo', ['itens' => $itens]);
        }

        $foi = '';
        $anterior = $relatorio['anterior'] === null ? null : mb_convert_case(Formatador::nomeDoMes($relatorio['anterior']), MB_CASE_TITLE);
        foreach ($relatorio['categorias'] as $item) {
            $categoria = $item['categoria'];
            $url = $enderecoDoPerfil . '/movimentacoes?' . http_build_query(['categoria' => $categoria->id, 'periodo' => $mes]);
            $foi .= '<a class="relatorio__categoria" href="' . h($url) . '">'
                . '<span class="relatorio__cabeca"><span>' . h($categoria->nome) . '</span> <strong>' . h($moeda($item['valor'])) . '</strong></span>'
                . $this->element('Financeiro.graficos/medidor', ['valor' => $item['valor'], 'total' => $relatorio['maior'], 'cor' => $lista->aparencia($categoria)['cor'], 'tamanho' => 'normal'])
                . ($anterior === null ? '' : '<span class="relatorio__anterior">' . h("$anterior: " . $moeda($item['anterior'])) . '</span>') . '</a>';
        }
        if ($foi === '') {
            $foi = '<p class="relatorio__frase">' . h("Nenhum gasto em $nomeDoMes.") . '</p>';
        }
        $foi = $this->element('Financeiro.relatorios/despesas_e_investimentos', ['relatorio' => $relatorio, 'despesas' => $foi, 'enderecoDoPerfil' => $enderecoDoPerfil, 'anterior' => $anterior]);
        ?>
        <div class="relatorio__colunas">
            <div class="relatorio__coluna">
                <?= $this->element('secao', [
                    'id' => 'sobrou',
                    'titulo' => $blocos['sobrou'],
                    'conteudo' => '<div class="relatorio__corpo">' . $sobrou . '</div>',
                ]) ?>
                <?php if ($blocos['deOndeVeio']) : ?>
                    <?php
                    $veio = $entradas === []
                        ? '<p class="relatorio__frase">' . h("Nenhuma entrada em $nomeDoMes.") . '</p>'
                        : $this->element('resumo', ['itens' => array_map(fn(array $item): array => ['rotulo' => $item['nome'], 'valor' => $moeda($item['valor'])], $entradas)]);
                    ?>
                    <?= $this->element('secao', [
                        'id' => 'de-onde-veio',
                        'titulo' => 'De onde veio o dinheiro?',
                        'conteudo' => '<div class="relatorio__corpo">' . $veio . '</div>',
                    ]) ?>
                <?php else : ?>
                    <?= $this->element('secao', [
                        'id' => 'como-paguei',
                        'titulo' => "Como paguei os gastos de $nomeDoMes?",
                        'conteudo' => '<div class="relatorio__corpo">' . $paguei . '</div>',
                    ]) ?>
                <?php endif; ?>
            </div>
            <div class="relatorio__coluna">
                <?= $this->element('secao', [
                    'id' => 'para-onde-foi',
                    'titulo' => $blocos['foi'],
                    'conteudo' => '<div class="relatorio__categorias">' . $foi . '</div>',
                ]) ?>
            </div>
        </div>
    <?php endif; ?>
</div>
