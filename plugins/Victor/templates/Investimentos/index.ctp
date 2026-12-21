<?php
/**
 * Investimentos (HU-21): as aplicações com o objetivo, o tipo e o saldo. Tocar numa abre a
 * edição. As arquivadas ficam embaixo. A tela do Figma (Co-investimentos e Ce-investimentos),
 * com o total, os objetivos e o rendimento, chega na HU-22.
 *
 * @var \App\View\AppView $this
 * @var list<array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int}> $investimentos
 * @var list<array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int}> $arquivados
 */
use App\Apoio\Formatador;
use Financeiro\Enum\TipoInvestimento;

$lista = '/pessoal/investimentos';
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
$linhas = function (array $itens, bool $arquivados) use ($lista): string {
    $html = '';
    foreach ($itens as $item) {
        /** @var \Financeiro\Model\Entity\Investimento $investimento */
        $investimento = $item['investimento'];
        $partes = [TipoInvestimento::tryFrom($investimento->tipo)?->rotulo() ?? TipoInvestimento::Outro->rotulo()];
        if ($investimento->objetivo !== null) {
            array_unshift($partes, $investimento->objetivo->nome);
        }
        if ($arquivados) {
            $partes[] = 'arquivado';
        }
        $html .= $this->element('linha', [
            'titulo' => (string)$investimento->conta?->nome,
            'descricao' => implode(', ', $partes),
            'icone' => $arquivados ? 'archive' : 'trend-up',
            'cor' => $arquivados ? 'principal' : 'sucesso',
            'url' => "$lista/{$investimento->id}/editar",
            'tipo' => null,
            'valor' => $arquivados ? null : Formatador::formatarMoeda($item['saldo']),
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
echo $botao(['texto' => 'Novo investimento', 'icone' => 'plus', 'url' => "$lista/novo"]);
$this->end();
?>
<div class="investimentos">
    <?php if ($investimentos === []) : ?>
        <?= $this->element('estado_vazio', [
            'titulo' => 'Nenhum investimento ainda',
            'texto' => 'Cadastre suas aplicações com o objetivo de cada uma para acompanhar quanto tem e quanto rende.',
            'acao' => $botao(['texto' => 'Cadastrar o primeiro investimento', 'icone' => 'plus', 'url' => "$lista/novo"]),
        ]) ?>
    <?php else : ?>
        <?= $bloco('aplicacoes', 'Aplicações', $linhas($investimentos, false)) ?>
    <?php endif; ?>
    <?php if ($arquivados !== []) : ?>
        <?= $bloco('arquivados', 'Arquivados', $linhas($arquivados, true)) ?>
    <?php endif; ?>
</div>
