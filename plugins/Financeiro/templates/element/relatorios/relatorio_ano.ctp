<?php
/**
 * Relatório do ano (HU-30; Figma: Co-relatórios-ano e Ce-relatórios-ano).
 *
 * À esquerda, "Entrou e saiu": receitas, despesas e quanto sobrou, o gráfico mês a mês e o
 * aviso do mês em andamento; à direita, cada categoria com a porcentagem do que foi gasto
 * e investido e o valor, levando a Movimentações do ano. Celular: uma coluna. Com mais de um ano, um select.
 *
 * @var \App\View\AppView $this
 * @var string $enderecoDoPerfil /pessoal ou /vr.
 * @var array<string, mixed> $relatorio Relatorio::doAno()
 * @var array<string, string> $anos Os anos para escolher ("2027" => "Ano de 2027").
 * @var \Cake\I18n\Date $mes O mês da aba do mês.
 * @var \Financeiro\Service\ListaDeCategorias $lista Para a cor de cada categoria.
 */
use App\Apoio\Formatador;
use Financeiro\Service\Relatorio;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
// Negativo no investimento: resgatou mais do que aplicou.
$ano = $relatorio['ano'];
$bloco = fn(string $id, string $titulo, string $conteudo): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => '<div class="relatorio__corpo">' . $conteudo . '</div>',
]);
?>
<div class="relatorio" x-data="filtros">
    <?= $this->element('Financeiro.navegacao/abas_periodo', [
        'enderecoDoMes' => $enderecoDoPerfil . '/relatorios',
        'enderecoDoAno' => $enderecoDoPerfil . '/relatorios/ano',
        'mes' => $mes,
        'noAno' => true,
        'opcoes' => $anos,
    ]) ?>

    <?php if ($relatorio['vazio']) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => "Nenhuma movimentação em $ano",
            'texto' => 'Quando houver receitas ou gastos no ano, o resumo aparece aqui.',
            'acao' => null,
        ]) ?>
    <?php else : ?>
        <?php
        $sobra = $relatorio['sobra'];
        $entrou = $this->element('resumo', ['itens' => [
            ['rotulo' => 'Receitas', 'valor' => $moeda($relatorio['receitas']), 'cor' => 'entrada'],
            ['rotulo' => 'Despesas', 'valor' => $moeda($relatorio['despesas']), 'cor' => 'saida'],
            ...($relatorio['fora']['investido'] === 0 ? [] : [['rotulo' => $relatorio['fora']['investido'] < 0 ? 'Resgatado' : 'Investido', 'valor' => $moeda(abs($relatorio['fora']['investido'])), 'cor' => 'aplicacao']]),
            ['rotulo' => $sobra < 0 ? 'Faltou' : 'Sobrou', 'valor' => $moeda(abs($sobra)), 'cor' => 'principal'],
        ]])
            . '<p class="relatorio__ajuste">' . h(Relatorio::explicacao($relatorio['fora'])) . '</p>'
            . $this->element('Financeiro.graficos/grafico_colunas', [
                'meses' => array_map(fn(array $item): array => [
                    'rotulo' => mb_substr(Formatador::nomeDoMes($item['mes']), 0, 3),
                ] + $item, $relatorio['meses']),
                'descricao' => "Receitas, despesas e investimentos de $ano",
            ]);
        if ($relatorio['emAndamento'] !== null) {
            $entrou .= '<p class="relatorio__ajuste">' . h(mb_convert_case(Formatador::nomeDoMes($relatorio['emAndamento']), MB_CASE_TITLE) . ' ainda não terminou.') . '</p>';
        }

        $foi = '';
        foreach ($relatorio['categorias'] as $item) {
            $categoria = $item['categoria'];
            $url = $enderecoDoPerfil . '/movimentacoes?' . http_build_query(['categoria' => $categoria->id, 'periodo' => (string)$ano]);
            $foi .= '<a class="relatorio__categoria" href="' . h($url) . '">'
                . '<span class="relatorio__cabeca"><span class="relatorio__nome">' . h($categoria->nome) . '</span> '
                . '<span class="relatorio__parte">' . h($item['porcentagem'] . '%') . '</span> <strong>' . h($moeda($item['valor'])) . '</strong></span>'
                . $this->element('Financeiro.graficos/medidor', ['valor' => $item['valor'], 'total' => $relatorio['maior'], 'cor' => $lista->aparencia($categoria)['cor'], 'tamanho' => 'normal'])
                . '</a>';
        }
        if ($foi === '') {
            $foi = '<p class="relatorio__frase">' . h("Nenhum gasto em $ano.") . '</p>';
        }
        $foi = $this->element('Financeiro.relatorios/despesas_e_investimentos', ['relatorio' => $relatorio, 'despesas' => $foi, 'enderecoDoPerfil' => $enderecoDoPerfil, 'anterior' => null]);
        ?>
        <div class="relatorio__colunas">
            <div class="relatorio__coluna">
                <?= $bloco('entrou-e-saiu', "Entrou e saiu em $ano", $entrou) ?>
            </div>
            <div class="relatorio__coluna">
                <?= $bloco('para-onde-foi', 'Para onde foi o dinheiro no ano?', '<div class="relatorio__categorias">' . $foi . '</div>') ?>
            </div>
        </div>
    <?php endif; ?>
</div>
