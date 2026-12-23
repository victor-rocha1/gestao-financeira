<?php
/**
 * O que muda antes de restaurar (HT-08): os registros e o saldo de cada conta, agora e na cópia,
 * dos dois perfis. O que muda fica em destaque.
 *
 * @var \App\View\AppView $this
 * @var string $endereco
 * @var string $nome O arquivo da cópia.
 * @var \Cake\I18n\DateTime $criada_em
 * @var list<array{nome: string, agora: int, copia: int}> $registros
 * @var list<array{nome: string, perfil: string, agora: int|null, copia: int|null}> $saldos
 */
use App\Apoio\Formatador;
use Cake\Core\Configure;
use Cake\I18n\Date;

$quando = Formatador::formatarData(new Date($criada_em)) . ' de ' . $criada_em->format('Y, H:i');
$tabela = function (string $rotulo, array $itens, callable $formatar): string {
    $html = '<table class="restaurar__tabela"><thead><tr><th scope="col">' . h($rotulo) . '</th><th scope="col">Agora</th><th scope="col">Na cópia</th></tr></thead><tbody>';
    foreach ($itens as $item) {
        $html .= '<tr' . ($item['agora'] === $item['copia'] ? '' : ' class="restaurar__muda"') . '><th scope="row">' . h($item['nome']) . '</th>'
            . '<td>' . h($formatar($item['agora'])) . '</td><td>' . h($formatar($item['copia'])) . '</td></tr>';
    }

    return $html . '</tbody></table>';
};
$contas = array_map(fn(array $item): array => [
    'nome' => $item['nome'] . ' (' . Configure::read('identidade.perfis.' . $item['perfil'] . '.nome') . ')',
] + $item, $saldos);
$muda = array_filter([...$registros, ...$saldos], fn(array $item): bool => $item['agora'] !== $item['copia']) !== [];
$comparacao = $tabela('Saldos', $contas, fn(?int $valor): string => $valor === null ? 'Não existe' : Formatador::formatarMoeda($valor))
    . $tabela('Registros', $registros, fn(int $total): string => (string)$total);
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
$confirmar = $this->element('aviso_fixo', [
    'tipo' => 'erro',
    'titulo' => 'Troca tudo, nos dois perfis',
    'texto' => 'O que foi lançado ou mudado depois da cópia sai. Antes de trocar, o sistema guarda uma cópia do que está no ar: dá para voltar a ela.',
    'link' => null,
])
    . ($muda ? '' : '<p class="restaurar__ajuda">Os números são os mesmos de agora. Nomes, categorias e preferências ainda podem mudar.</p>')
    . $this->Form->create(null, ['url' => $endereco . '/' . $nome, 'class' => 'restaurar__acoes'])
    . $botao(['texto' => 'Cancelar', 'variacao' => 'secundario', 'url' => $endereco])
    . $botao(['texto' => 'Restaurar esta cópia', 'variacao' => 'perigo', 'tipo' => 'submit'])
    . $this->Form->end();
?>
<div class="configuracoes">
    <div class="configuracoes__coluna">
        <?= $this->element('secao', ['id' => 'muda', 'titulo' => 'O que muda', 'conteudo' => $comparacao, 'complemento' => null, 'descricao' => 'Cópia de ' . $quando . '.']) ?>
    </div>
    <div class="configuracoes__coluna">
        <?= $this->element('secao', ['id' => 'confirmar', 'titulo' => 'Restaurar', 'conteudo' => $confirmar, 'complemento' => null, 'descricao' => null]) ?>
    </div>
</div>
