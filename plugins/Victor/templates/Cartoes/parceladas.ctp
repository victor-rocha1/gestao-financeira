<?php
/**
 * Compras parceladas (HU-19; Figma: Co-parceladas e Ce-parceladas). Computador: o que falta e
 * as compras em andamento à esquerda, "Quando o peso diminui" à direita. Celular: uma coluna,
 * nessa ordem. Tocar numa compra abre o detalhe (HU-12).
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $parceladas ListaDeParceladas::resumo()
 * @var array<\Financeiro\Model\Entity\Cartao> $cartoes Os cartões ativos, para as abas.
 * @var \Cake\I18n\Date $mes O mês de hoje.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
// Sem parcela a pagar na fatura do mês (já paga ou fechada antes da compra), a da próxima.
$daFatura = $parceladas['noMes'] > 0 || $parceladas['meses'] === [] ? $mes : new Date(array_key_first($parceladas['meses']));
$naFatura = $parceladas['noMes'] > 0 ? $parceladas['noMes'] : (int)current($parceladas['meses']);
$curto = fn(Date $data): string => mb_substr(Formatador::nomeDoMes($data), 0, 3) . ' ' . $data->year;
?>
<div class="cartoes">
    <?= $this->element('Victor.abas_cartoes', ['cartoes' => $cartoes, 'atual' => 'parceladas', 'mes' => $mes->format('Y-m')]) ?>

    <?php if ($parceladas['compras'] === []) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhuma compra parcelada',
            'texto' => 'As compras parceladas no cartão aparecem aqui, com quanto falta e quando terminam.',
            'acao' => null,
        ]) ?>
    <?php else : ?>
        <div class="extrato__colunas parceladas">
            <div class="extrato__coluna extrato__coluna--principal">
                <section class="secao" aria-labelledby="resumo-titulo">
                    <h2 class="sr-only" id="resumo-titulo">Resumo</h2>
                    <?= $this->element('resumo', ['itens' => [
                        ['rotulo' => 'Falta pagar', 'valor' => $moeda($parceladas['falta'])],
                        ['rotulo' => 'Na fatura de ' . Formatador::nomeDoMes($daFatura), 'valor' => $moeda($naFatura)],
                    ]]) ?>
                </section>
                <section class="secao" aria-labelledby="andamento-titulo">
                    <h2 class="secao__titulo" id="andamento-titulo">Em andamento</h2>
                    <ul class="parceladas__lista">
                        <?php foreach ($parceladas['compras'] as $compra) : ?>
                            <?php $feito = (int)round(100 * $compra['pagas'] / $compra['parcelas']); ?>
                            <li>
                                <a class="parcelada" href="<?= h($this->Url->build('/pessoal/movimentacoes/' . $compra['id'])) ?>">
                                    <span class="parcelada__topo">
                                        <span class="linha__icone linha__icone--<?= h($compra['cor']) ?>"><?= $this->element('icone', ['nome' => $compra['icone'], 'preenchido' => true]) ?></span>
                                        <span class="parcelada__nome">
                                            <span class="parcelada__titulo"><?= h($compra['titulo']) ?></span>
                                            <span class="parcelada__cartao"><?= h($compra['cartao']) ?></span>
                                        </span>
                                        <span class="parcelada__valor">
                                            <span class="parcelada__parcela"><?= h($moeda($compra['parcela'])) ?></span>
                                            <span class="parcelada__cartao">por mês</span>
                                        </span>
                                    </span>
                                    <svg class="parcelada__progresso" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="parcelada__fundo" width="100" height="10"/><rect class="parcelada__feito grafico-ano__preenchido--<?= h($compra['cor_do_cartao']) ?>" width="<?= $feito ?>" height="10"/></svg>
                                    <span class="parcelada__rodape">
                                        <span><?= h("{$compra['pagas']} de {$compra['parcelas']} pagas") ?></span>
                                        <span><?= h('Falta ' . $moeda($compra['falta']) . ', até ' . $curto($compra['ate'])) ?></span>
                                    </span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            </div>
            <div class="extrato__coluna extrato__coluna--lado">
                <?php
                $barras = [];
                foreach ($parceladas['meses'] as $inicio => $total) {
                    $barras[] = ['rotulo' => mb_substr(Formatador::nomeDoMes(new Date($inicio)), 0, 3), 'valor' => $total];
                }
                $cor = $parceladas['compras'][0]['cor_do_cartao'];
                $fim = $parceladas['livreEm'] === null ? '' : '<p class="parceladas__fim">' . h('Em ' . Formatador::nomeDoMes($parceladas['livreEm']) . ($parceladas['livreEm']->year === $mes->year ? '' : ' de ' . $parceladas['livreEm']->year) . ' não resta nenhuma parcela.') . '</p>';
                ?>
                <?= $this->element('secao', [
                    'id' => 'peso',
                    'titulo' => 'Gastos por mês',
                    'conteudo' => ($barras === [] ? '' : $this->element('Financeiro.grafico_barras', ['barras' => $barras, 'cor' => $cor])) . $fim,
                    'complemento' => null,
                    'descricao' => null,
                ]) ?>
            </div>
        </div>
    <?php endif; ?>
</div>
