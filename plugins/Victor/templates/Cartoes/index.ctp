<?php
/**
 * Cartões (HU-15 e HU-17; Figma: Co-carto-es e Ce-carto-es): cada cartão com a arte, o total
 * das compras do mês, as compras por categoria e as faturas fechada e aberta. Tocar no cartão
 * abre a página dele; tocar numa fatura abre a fatura. Os arquivados ficam embaixo.
 *
 * No protótipo há ainda as abas Parceladas (HU-19) e Bradesco (o extrato, que aqui abre por
 * Contas bancárias, HU-13).
 *
 * @var \App\View\AppView $this
 * @var array<\Financeiro\Model\Entity\Cartao> $cartoes
 * @var list<array{cartao: \Financeiro\Model\Entity\Cartao, compras: array, faturas: list<array>}> $paineis
 * @var \Cake\I18n\Date $mes O mês de hoje.
 * @var array<\Financeiro\Model\Entity\Cartao> $arquivados
 */
use App\Apoio\Formatador;
use Financeiro\Service\FaturasDoCartao;

$lista = '/pessoal/cartoes';
$nomeDoMes = Formatador::nomeDoMes($mes);
// O element() junta as variáveis da tela com as passadas: cada chamada leva todas as chaves.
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
echo $botao(['texto' => 'Novo cartão', 'variacao' => $cartoes === [] ? 'secundario' : 'principal', 'icone' => 'plus', 'url' => "$lista/novo"]);
$this->end();
?>
<?php if ($cartoes === []) : ?>
    <?= $this->element('estado_vazio', [
        'titulo' => 'Nenhum cartão ainda',
        'texto' => 'Cadastre seu cartão de crédito para lançar as compras e ver as faturas.',
        'acao' => $botao(['texto' => 'Cadastrar o primeiro cartão', 'icone' => 'plus', 'url' => "$lista/novo"]),
    ]) ?>
<?php else : ?>
    <div class="cartoes">
        <?= $this->element('Victor.abas_cartoes', ['cartoes' => $cartoes, 'atual' => null, 'mes' => $mes->format('Y-m')]) ?>
        <div class="cartoes__grade">
            <?php foreach ($paineis as $painel) : ?>
                <?php
                /** @var \Financeiro\Model\Entity\Cartao $cartao */
                $cartao = $painel['cartao'];
                $nome = (string)$cartao->conta?->nome;
                $titulo = "cartao-{$cartao->id}-nome";
                ?>
                <section class="secao cartao-painel" aria-labelledby="<?= $titulo ?>">
                    <a class="cartao-painel__cabecalho" href="<?= h($this->Url->build("$lista/{$cartao->id}")) ?>">
                        <?= $this->element('Financeiro.arte_cartao', ['banco' => $cartao->conta?->banco, 'marca' => $cartao->conta?->banco ?? $nome, 'tamanho' => 'pequena']) ?>
                        <span class="cartao-painel__titulo">
                            <h2 class="cartao-painel__nome" id="<?= $titulo ?>"><?= h($nome) ?></h2>
                            <span class="cartao-painel__tipo">Crédito</span>
                        </span>
                        <span class="cartao-painel__valor">
                            <span class="cartao-painel__total"><?= h(Formatador::formatarMoeda($painel['compras']['total'])) ?></span>
                            <span class="cartao-painel__legenda"><span class="cartao-painel__longo">em compras </span>em <?= h($nomeDoMes) ?></span>
                        </span>
                    </a>
                    <h3 class="cartao-painel__subtitulo">Por categoria</h3>
                    <?php if ($painel['compras']['categorias'] === []) : ?>
                        <p class="cartao-painel__nada">Nenhuma compra em <?= h($nomeDoMes) ?>.</p>
                    <?php else : ?>
                        <ul class="cartao-painel__categorias">
                            <?php foreach ($painel['compras']['categorias'] as $categoria) : ?>
                                <li class="cartao-painel__categoria">
                                    <span class="cartao-painel__icone cartao-painel__icone--<?= h($categoria['cor']) ?>"><?= $this->element('icone', ['nome' => $categoria['icone'] ?? 'tag', 'preenchido' => true]) ?></span>
                                    <span class="cartao-painel__categoria-nome"><?= h($categoria['nome']) ?></span>
                                    <span class="cartao-painel__categoria-valor"><?= h(Formatador::formatarMoeda($categoria['total'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <div class="cartao-painel__faturas">
                        <?php foreach ($painel['faturas'] as $fatura) : ?>
                            <a class="cartao-painel__fatura" href="<?= h($this->Url->build("$lista/{$cartao->id}/faturas/" . $fatura['mes']->format('Y-m'))) ?>">
                                <span class="cartao-painel__fatura-texto">
                                    <span class="cartao-painel__fatura-nome">Fatura de <?= h(Formatador::nomeDoMes($fatura['mes'])) ?>, <?= h(FaturasDoCartao::vencimento($fatura['situacao'])) ?> <?= h(Formatador::formatarData($fatura['vence_em'])) ?></span>
                                    <span class="cartao-painel__fatura-valor"><?= h(Formatador::formatarMoeda($fatura['total'])) ?></span>
                                </span>
                                <?= $this->element('Victor.situacao_fatura', ['situacao' => $fatura['situacao']]) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
<?php if ($arquivados !== []) : ?>
    <?php
    $linhas = '';
    foreach ($arquivados as $cartao) {
        $linhas .= $this->element('linha', [
            'titulo' => (string)$cartao->conta?->nome,
            'descricao' => 'Arquivado',
            'icone' => 'archive',
            'cor' => 'principal',
            'url' => "$lista/{$cartao->id}/editar",
            'tipo' => null,
            'valor' => null,
            'atributos' => [],
        ]);
    }
    ?>
    <?= $this->element('secao', [
        'id' => 'cartoes-arquivados',
        'titulo' => 'Arquivados',
        'conteudo' => $linhas,
        'complemento' => null,
        'descricao' => null,
    ]) ?>
<?php endif; ?>
