<?php
/**
 * Investimentos (HU-21 e HU-22; Figma: Co-investimentos e Ce-investimentos): no topo, o seu
 * saldo, quanto aplicou e quanto rendeu; embaixo, as aplicações por banco, com o objetivo, o
 * saldo e o que rendeu, e ao lado a evolução do saldo no ano. Tocar numa aplicação abre os
 * detalhes. As arquivadas ficam no fim. Aplicação com parte de outra pessoa
 * (HU-25) vira duas linhas, a sua e a dela, com a barra dividida no banco.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $resumo ListaDeInvestimentos::resumo()
 * @var list<array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int, aplicado: int, rendeu: int}> $arquivados
 * @var array<string, mixed> $periodo O rendimento do mês ou do ano: ver o elemento investimentos/rendimento.
 * @var bool $umaPessoa Só uma pessoa cadastrada: é a mãe.
 * @var array<string, array{nome: string, saldo: int, desde: string, nomes: list<string>}> $categorias As do Atualizar saldo (HU-23).
 * @var \Financeiro\Form\SaldoDoInvestimentoForm $formDoSaldo
 * @var bool $abrirSaldo O modal abre sozinho (voltou com erro).
 * @var string $chave A chave do envio do Atualizar saldo.
 * @var \Cake\I18n\Date $hoje
 */
use App\Apoio\Formatador;
use Financeiro\Enum\Banco;
use Financeiro\Enum\TipoInvestimento;

$lista = '/pessoal/investimentos';
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$linhas = function (array $itens, bool $arquivados) use ($lista, $moeda, $umaPessoa): string {
    $html = '';
    foreach ($itens as $item) {
        /** @var \Financeiro\Model\Entity\Investimento $investimento */
        $investimento = $item['investimento'];
        $tipo = TipoInvestimento::tryFrom($investimento->tipo) ?? TipoInvestimento::Outro;
        $partes = [];
        if ($investimento->objetivo !== null) {
            $partes[] = $investimento->objetivo->nome;
        }
        $partes[] = match ($investimento->resgate) {
            'no_dia' => 'sai no mesmo dia',
            'no_vencimento' => $investimento->vence_em === null
                ? 'sai no vencimento'
                : 'sai em ' . Formatador::formatarData($investimento->vence_em) . ' de ' . $investimento->vence_em->year,
            default => null,
        };
        $partes = array_values(array_filter($partes));
        if ($partes === []) {
            $partes = [$tipo->rotulo()];
        }
        if ($arquivados) {
            $partes[] = 'arquivado';
        }
        $nome = (string)$investimento->conta?->nome;
        $dela = $arquivados ? null : $item['parte'];
        $html .= $this->element('linha', [
            'titulo' => $dela === null ? $nome : "$nome, sua parte",
            'descricao' => $dela === null ? ucfirst(implode(', ', $partes)) : (100 - $dela['porcentagem']) . '% da aplicação',
            'icone' => $arquivados ? 'archive' : $tipo->icone(),
            'cor' => $arquivados ? 'principal' : 'investimento',
            'url' => $arquivados ? "$lista/{$investimento->id}/editar" : "$lista/{$investimento->id}",
            'valor' => $arquivados ? null : $moeda($item['saldo'] - ($dela['saldo'] ?? 0)),
            'complemento' => $arquivados ? null : Formatador::formatarComSinal($item['rendeu'] - ($dela['rendeu'] ?? 0), true),
        ]);
        if ($dela !== null) {
            $html .= $this->element('linha', [
                'titulo' => $nome . ($umaPessoa ? ', da sua mãe' : ', de ' . $dela['nome']),
                'descricao' => $dela['porcentagem'] . '%, fora do seu patrimônio',
                'icone' => $tipo->icone(),
                'cor' => 'cinza',
                'url' => "$lista/{$investimento->id}",
                'valor' => $moeda($dela['saldo']),
                'complemento' => Formatador::formatarComSinal($dela['rendeu'], true),
            ]);
        }
    }

    return $html;
};

if ($resumo['ultimoSaldo'] !== null) {
    $this->set('subtitulo', 'Saldos informados por você em ' . Formatador::formatarData($resumo['ultimoSaldo']));
}
$this->start('acoes');
echo $this->element('botao', ['texto' => 'Novo investimento', 'variacao' => 'secundario', 'icone' => 'plus', 'url' => "$lista/novo"]);
if ($resumo['bancos'] !== []) {
    echo $this->element('botao', ['texto' => 'Aplicar ou resgatar', 'variacao' => 'secundario', 'url' => "$lista/movimentar/aplicar"]);
}
$this->end();

$arquivadas = $arquivados === [] ? '' : $this->element('secao', [
    'id' => 'arquivados',
    'titulo' => 'Arquivados',
    'conteudo' => $linhas($arquivados, true),
]);
?>
<?php if ($resumo['bancos'] === []) : ?>
    <div class="investimentos">
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhum investimento ainda',
            'texto' => 'Cadastre suas aplicações com o objetivo de cada uma para acompanhar quanto tem e quanto rende.',
            'acao' => $this->element('botao', ['texto' => 'Cadastrar o primeiro investimento', 'icone' => 'plus', 'url' => "$lista/novo"]),
        ]) ?>
        <?= $arquivadas ?>
    </div>
<?php else : ?>
<div class="investimentos">
    <section class="investimentos__painel" aria-label="Resumo dos investimentos">
        <?= $this->element('resumo', ['itens' => [
            ['rotulo' => 'Seu saldo', 'valor' => $moeda($resumo['saldo'])],
            ['rotulo' => 'Você aplicou', 'valor' => $moeda($resumo['aplicado'])],
            ['rotulo' => 'Rendeu até agora', 'valor' => Formatador::formatarComSinal($resumo['rendeu'], true), 'cor' => 'sucesso'],
        ]]) ?>
        <p class="investimentos__nota">Rendimento bruto, antes dos impostos.</p>
    </section>
    <?= $this->element('Victor.investimentos/rendimento', ['periodo' => $periodo]) ?>
    <div class="investimentos__colunas">
        <div class="investimentos__coluna">
            <?php foreach ($resumo['bancos'] as $grupo) : ?>
                <?php
                $banco = Banco::tryFrom((string)$grupo['banco']);
                $titulo = ($banco === null ? 'Em outros bancos' : 'No ' . $banco->rotulo()) . ', ' . $moeda($grupo['total']);
                $delas = array_sum(array_column(array_filter(array_column($grupo['itens'], 'parte')), 'saldo'));
                $barra = $delas === 0 ? '' : $this->element('Financeiro.graficos/barra_dividida', ['partes' => [
                    ['valor' => $grupo['total'] - $delas, 'cor' => 'investimento'],
                    ['valor' => $delas, 'cor' => 'mae'],
                ]]);
                ?>
                <?= $this->element('secao', [
                    'id' => 'banco-' . ($grupo['banco'] ?? 'outros'),
                    'titulo' => $titulo,
                    'conteudo' => $barra . $linhas($grupo['itens'], false),
                ]) ?>
            <?php endforeach; ?>
            <?= $arquivadas ?>
        </div>
        <div class="investimentos__coluna">
            <?= $this->element('secao', [
                'id' => 'evolucao',
                'titulo' => 'Evolução do seu saldo',
                'conteudo' => $this->element('Financeiro.graficos/grafico_linha', [
                    'pontos' => array_map(fn(array $mes): array => [
                        'rotulo' => mb_substr(Formatador::nomeDoMes($mes['mes']), 0, 3),
                        'valor' => $mes['valor'],
                    ], $resumo['evolucao']),
                    'descricao' => 'Seu saldo no fim de cada mês',
                ]) . '<p class="investimentos__nota">Inclui os aportes que você fez.</p>',
            ]) ?>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if ($categorias !== []) : ?>
    <?= $this->element('Victor.investimentos/atualizar_saldo', [
        'categorias' => $categorias,
        'fixa' => false,
        'form' => $formDoSaldo,
        'url' => '/pessoal/investimentos/saldo',
        'chave' => $chave,
        'hoje' => $hoje,
        'aberto' => $abrirSaldo,
    ]) ?>
<?php endif; ?>
