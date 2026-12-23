<?php
/**
 * Contas bancárias (HU-07; Figma: Co-contas-banca-rias e Ce-contas-banca-rias).
 *
 * Computador: o painel com o resumo e, embaixo, duas colunas (contas à esquerda; reservas, o
 * dinheiro da mãe e as arquivadas à direita). Celular: uma coluna, os blocos de ponta a ponta.
 * Todo valor vem do SaldosDasContas: nada é digitado.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $resumo SaldosDasContas::resumo()
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Enum\Banco;
use Financeiro\Enum\TipoConta;

$lista = '/pessoal/contas-bancarias';
$editar = fn(int $id): string => "$lista/$id/editar";
$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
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
$linha = fn(array $dados): string => $this->element('linha', $dados + [
    'descricao' => null,
    'cor' => 'principal',
    'url' => null,
    'tipo' => null,
    'valor' => null,
    'atributos' => [],
]);
$bloco = fn(string $id, string $titulo, string $conteudo, ?string $complemento = null): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => $complemento,
    'descricao' => null,
]);
$editarBotao = fn(int $id, string $nome): string => $botao([
    'texto' => 'Editar',
    'variacao' => 'discreto',
    'url' => $editar($id),
    'atributos' => ['aria-label' => "Editar $nome"],
]);
// Extrato da conta (HU-13): no cabeçalho do bloco, como no Figma, ao lado do Editar.
$acoesDaConta = fn(int $id, string $nome): string => '<div class="secao__acoes">' . $botao([
    'texto' => 'Ver entradas e retiradas',
    'variacao' => 'discreto',
    'url' => "$lista/$id/extrato",
    'atributos' => ['aria-label' => "Ver entradas e retiradas de $nome"],
]) . $editarBotao($id, $nome) . '</div>';

$nomes = array_map(fn(array $linhaConta): string => $linhaConta['conta']->nome, $resumo['contas']);
if (count($nomes) > 1) {
    $ultimo = array_pop($nomes);
    $this->set('subtitulo', implode(', ', $nomes) . ' e ' . $ultimo);
} elseif ($nomes !== []) {
    $this->set('subtitulo', $nomes[0]);
}

// Arquivadas: saem das listas e dos totais; o link leva à edição, onde se reativa.
$arquivadas = '';
if ($resumo['arquivadas'] !== []) {
    $linhas = '';
    foreach ($resumo['arquivadas'] as $conta) {
        $linhas .= $linha([
            'titulo' => $conta->nome,
            'descricao' => TipoConta::from($conta->tipo)->rotulo() . ', arquivada',
            'icone' => 'archive',
            'url' => $editar($conta->id),
        ]);
    }
    $arquivadas = $bloco('arquivadas', 'Arquivadas', $linhas);
}

$this->start('acoes');
echo $botao(['texto' => 'Nova conta', 'variacao' => 'secundario', 'icone' => 'plus', 'url' => "$lista/nova"]);
if ($resumo['contas'] !== []) {
    echo $botao(['texto' => 'Movimentar conta', 'icone' => 'arrows-left-right', 'url' => "$lista/movimentar"]);
}
$this->end();
?>
<?php if ($resumo['contas'] === []) : ?>
    <?= $this->element('estado_vazio', [
        'titulo' => 'Nenhuma conta ainda',
        'texto' => 'Cadastre seus bancos e a carteira para ver aqui quanto tem em cada lugar.',
        'acao' => $botao(['texto' => 'Cadastrar a primeira conta', 'icone' => 'plus', 'url' => "$lista/nova"]),
    ]) ?>
    <?= $arquivadas ?>
<?php else : ?>
<div class="contas">
    <section class="contas__painel" aria-label="Resumo das contas">
        <?= $this->element('resumo', ['itens' => [
            ['rotulo' => 'Saldo total', 'valor' => $moeda($resumo['total'])],
            ['rotulo' => 'Da sua mãe', 'valor' => $moeda($resumo['daPessoa']), 'cor' => 'mae'],
            ['rotulo' => 'Seu dinheiro', 'valor' => $moeda($resumo['seu']), 'cor' => 'principal'],
        ]]) ?>
    </section>
    <div class="contas__colunas">
        <div class="contas__coluna contas__coluna--principal">
            <?php foreach ($resumo['contas'] as $item) : ?>
                <?php
                /** @var \Financeiro\Model\Entity\Conta $conta */
                $conta = $item['conta'];
                $ehBanco = $conta->tipo === TipoConta::Banco->value;
                $banco = Banco::tryFrom((string)$conta->banco);
                $descricao = $ehBanco ? ($banco !== null ? 'Banco ' . $banco->rotulo() : 'Banco') : 'Dinheiro vivo';
                $dividida = $item['reservado'] !== 0 || $item['daPessoa'] !== 0;

                $corpo = '<div class="conta">'
                    . '<p class="conta__descricao">' . h($descricao) . '</p>'
                    . '<p class="conta__saldo">' . h($moeda($item['saldo'])) . '</p>';
                if ($ehBanco) {
                    $corpo .= $this->element('Financeiro.barra_dividida', ['partes' => [
                        ['valor' => $item['seu'], 'cor' => Banco::cor($conta->banco)],
                        ['valor' => $item['reservado'], 'cor' => 'reservas'],
                        ['valor' => $item['daPessoa'], 'cor' => 'mae'],
                    ]]);
                }
                if ($dividida) {
                    $partes = [['rotulo' => 'Seu, sem destino', 'valor' => $moeda($item['seu'])]];
                    if ($item['reservado'] !== 0) {
                        $partes[] = ['rotulo' => 'Seu, reservado', 'valor' => $moeda($item['reservado'])];
                    }
                    if ($item['daPessoa'] !== 0) {
                        $partes[] = ['rotulo' => 'Da sua mãe', 'valor' => $moeda($item['daPessoa']), 'cor' => 'mae'];
                    }
                    $corpo .= $this->element('resumo', ['itens' => $partes]);
                } elseif ($ehBanco) {
                    $nota = match (true) {
                        $item['saldo'] > 0 => 'Tudo seu.',
                        $item['saldo'] === 0 => 'Sem dinheiro nesta conta.',
                        default => 'Saldo negativo.',
                    };
                    if ($conta->conferida_em instanceof Date) {
                        $nota .= ' Conferida com o banco em ' . Formatador::formatarData($conta->conferida_em) . '.';
                    }
                    $corpo .= '<p class="conta__nota">' . h($nota) . '</p>';
                }
                $corpo .= '</div>';
                ?>
                <?= $bloco('conta-' . $conta->id, $conta->nome, $corpo, $acoesDaConta($conta->id, $conta->nome)) ?>
            <?php endforeach; ?>
        </div>
        <div class="contas__coluna">
            <?php
            $reservas = '';
            foreach ($resumo['reservas'] as $item) {
                $reservas .= $linha([
                    'titulo' => $item['reserva']->nome,
                    'descricao' => 'Guardado na ' . $item['conta']->nome,
                    'icone' => 'piggy-bank',
                    'cor' => 'roxo',
                    'valor' => $moeda($item['reserva']->valor_centavos),
                ]);
            }
            if ($reservas === '') {
                $reservas = '<p class="contas__nada">Nenhuma reserva ainda.</p>';
            }
            ?>
            <?= $bloco('reservas', 'Reservas', $reservas) ?>

            <?php foreach ($resumo['pessoas'] as $item) : ?>
                <?php
                /** @var \Financeiro\Model\Entity\Conta $pessoa */
                $pessoa = $item['conta'];
                $guardado = '';
                foreach ($item['guardado'] as $onde) {
                    $guardado .= $linha([
                        'titulo' => 'Dela, guardado com você',
                        'descricao' => ($onde['conta']->tipo === TipoConta::Investimento->value ? 'Na aplicação ' : 'Na ') . $onde['conta']->nome,
                        'icone' => 'user',
                        'cor' => 'petroleo',
                        'valor' => $moeda($onde['valor']),
                    ]);
                }
                if ($guardado === '') {
                    $guardado = '<p class="contas__nada">Nada dela guardado com você.</p>';
                }
                // A parte dela nos gastos divididos que ainda não voltou (HU-36).
                if ($item['deve'] > 0) {
                    $guardado .= $linha([
                        'titulo' => 'Ela te deve',
                        'descricao' => 'Dos gastos divididos',
                        'icone' => 'arrow-u-up-left',
                        'cor' => 'petroleo',
                        'valor' => $moeda($item['deve']),
                    ]);
                }
                // No Pessoal, a pessoa é a mãe (Figma). Com mais de uma, cada bloco leva o nome.
                $titulo = count($resumo['pessoas']) === 1 ? 'Com a sua mãe' : 'Com ' . $pessoa->nome;
                ?>
                <?= $bloco('pessoa-' . $pessoa->id, $titulo, $guardado, $editarBotao($pessoa->id, $pessoa->nome)) ?>
            <?php endforeach; ?>

            <?= $arquivadas ?>
        </div>
    </div>
</div>
<?php endif; ?>
