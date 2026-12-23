<?php
/**
 * Contas fixas e assinaturas (HU-31; protótipo em docs/prototipos/HU-31, config-1440): as duas
 * listas, cada linha levando à edição. Fica em Configurações.
 *
 * @var \App\View\AppView $this
 * @var string $enderecoDoPerfil /pessoal ou /vr.
 * @var list<\Financeiro\Model\Entity\Recorrencia> $contas
 * @var list<\Financeiro\Model\Entity\Recorrencia> $assinaturas
 */
use App\Apoio\Formatador;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Service\ChecklistDoMes;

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
echo $botao(['texto' => 'Nova conta fixa', 'icone' => 'plus', 'url' => $enderecoDoPerfil . '/contas-fixas/nova']);
$this->end();

if ($contas === [] && $assinaturas === []) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Nenhuma conta fixa ainda',
        'texto' => 'Cadastre as contas que você paga todo mês e as assinaturas: elas aparecem no Início para conferir o que já foi pago.',
        'acao' => $botao(['texto' => 'Cadastrar conta fixa', 'icone' => 'plus', 'url' => $enderecoDoPerfil . '/contas-fixas/nova']),
    ]);

    return;
}

$linha = function ($item) use ($enderecoDoPerfil): string {
    $tipo = TipoRecorrencia::from((string)$item->get('tipo'));
    $conta = $item->get('investimento')?->conta ?? $item->get('conta');
    $onde = ChecklistDoMes::onde($conta?->nome, $item->get('investimento') !== null ? 'investimento' : $conta?->tipo);
    $descricao = $tipo === TipoRecorrencia::Fatura
        ? 'Fatura do cartão, vence dia ' . $item->get('dia_vencimento')
        : $tipo->rotulo() . ', ' . ($tipo === TipoRecorrencia::Aplicacao ? 'até o dia ' : 'todo dia ') . $item->get('dia_vencimento');

    return $this->element('linha', [
        'titulo' => (string)$item->get('nome'),
        'descricao' => $descricao . ($onde === null ? '' : ", $onde"),
        'icone' => null,
        'cor' => 'principal',
        'url' => $enderecoDoPerfil . '/contas-fixas/' . $item->id . '/editar',
        'tipo' => null,
        'valor' => $tipo === TipoRecorrencia::Fatura ? 'Valor da fatura' : Formatador::formatarMoeda((int)$item->get('valor_centavos')),
        'complemento' => null,
        'atributos' => [],
    ]);
};
$soma = fn(array $itens): int => array_sum(array_map(fn($item): int => (int)$item->get('valor_centavos'), $itens));
$secao = fn(string $id, string $titulo, string $descricao, array $itens): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'descricao' => $descricao,
    'complemento' => null,
    'conteudo' => implode('', array_map($linha, $itens)),
]);
$temFatura = array_filter($contas, fn($item): bool => $item->get('tipo') === TipoRecorrencia::Fatura->value) !== [];
?>
<div class="contas-fixas">
    <?php if ($contas !== []) : ?>
        <?= $secao('contas-fixas', 'Contas fixas', count($contas) . ' por mês, ' . Formatador::formatarMoeda($soma($contas)) . ($temFatura ? ' sem a fatura' : ''), $contas) ?>
    <?php endif; ?>
    <?php if ($assinaturas !== []) : ?>
        <?= $secao('assinaturas', 'Assinaturas', count($assinaturas) . ' por mês, ' . Formatador::formatarMoeda($soma($assinaturas)), $assinaturas) ?>
    <?php endif; ?>
</div>
