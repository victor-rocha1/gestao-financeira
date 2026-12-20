<?php
/**
 * Cartões (HU-15): os cartões de crédito cadastrados, com os dias e o limite, e o cadastro.
 * A tela completa do Figma (Co-carto-es: compras por categoria e faturas) chega com a HU-17.
 *
 * @var \App\View\AppView $this
 * @var array<\Financeiro\Model\Entity\Cartao> $cartoes
 * @var array<\Financeiro\Model\Entity\Cartao> $arquivados
 */
use App\Apoio\Formatador;

$lista = '/pessoal/cartoes';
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
$linhas = function (array $cartoes, bool $arquivados): string {
    $html = '';
    foreach ($cartoes as $cartao) {
        $html .= $this->element('linha', [
            'titulo' => (string)$cartao->conta?->nome,
            'descricao' => $arquivados
                ? 'Arquivado'
                : sprintf('Fecha dia %d, vence dia %d', $cartao->dia_fechamento, $cartao->dia_vencimento),
            'icone' => $arquivados ? 'archive' : 'credit-card',
            'cor' => 'principal',
            'url' => "/pessoal/cartoes/{$cartao->id}/editar",
            'tipo' => null,
            'valor' => $arquivados ? null : 'Limite ' . Formatador::formatarMoeda($cartao->limite_centavos),
            'atributos' => [],
        ]);
    }

    return $html;
};
$bloco = fn(string $id, string $titulo, string $conteudo): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => null,
    'descricao' => null,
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
        <?= $bloco('cartoes-ativos', 'Seus cartões', $linhas($cartoes, false)) ?>
    </div>
<?php endif; ?>
<?php if ($arquivados !== []) : ?>
    <?= $bloco('cartoes-arquivados', 'Arquivados', $linhas($arquivados, true)) ?>
<?php endif; ?>
