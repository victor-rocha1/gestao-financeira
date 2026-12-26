<?php
/**
 * Os campos dos tetos, no Orçamento e no passo 7 da Abertura, tudo de uma vez: até quanto pode
 * chegar a fatura de cada cartão, quanto guardar nos investimentos e quanto dá para gastar por mês
 * em cada categoria inteira ou só numa parte dela. Embaixo do nome, o que já foi gasto, para ajudar
 * a escolher. A parte sem gasto e sem teto fica recolhida. As contas fixas e as assinaturas não
 * aparecem, e a principal que tem uma delas mostra só as outras partes.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $tetos OrcamentoDoMes::camposDosTetos()
 */
use App\Apoio\Formatador;
use Financeiro\Model\Entity\Categoria;

$nomeDoMes = Formatador::nomeDoMes($tetos['mes']);
// `campo` é o grupo do formulário: tetos (por categoria), faturas (por cartão) ou investimentos.
$prefixos = ['tetos' => 'teto-', 'faturas' => 'teto-fatura-', 'investimentos' => 'guardar-'];
$linha = function (string $campo, int $id, string $nome, ?string $jaGasto, ?int $teto, bool $parte = false) use ($tetos, $prefixos): string {
    $atual = $teto === null ? '' : Formatador::formatarCampo($teto);
    $digitado = $tetos['digitados'][$campo][$id] ?? null;
    $erro = $tetos['erros'][$campo][$id] ?? null;
    $idDoCampo = $prefixos[$campo] . $id;

    return '<div class="campo tetos__linha' . ($parte ? ' tetos__linha--parte' : '') . ($erro === null ? '' : ' campo--erro') . '">'
        . '<label class="tetos__nome" for="' . $idDoCampo . '">' . h($nome)
        . ($jaGasto === null ? '' : ' <span class="tetos__gasto">' . h($jaGasto) . '</span>') . '</label>'
        . '<input type="text" id="' . $idDoCampo . '" name="' . $campo . '[' . $id . ']" inputmode="decimal" autocomplete="off" placeholder="' . ($campo === 'investimentos' ? '0,00' : 'Sem teto') . '" value="'
        . h(is_string($digitado) ? $digitado : $atual) . '"' . ($erro === null ? '' : ' aria-invalid="true" aria-describedby="' . $idDoCampo . '-erro"') . '>'
        . ($erro === null ? '' : '<p class="campo__erro" id="' . $idDoCampo . '-erro">' . h($erro) . '</p>') . '</div>';
};
$daCategoria = function (Categoria $categoria, bool $parte, ?string $nome = null) use ($linha, $tetos, $nomeDoMes): string {
    $id = (int)$categoria->id;
    $gasto = $tetos['gastos'][$id] ?? 0;

    return $linha('tetos', $id, $nome ?? (string)$categoria->nome, $gasto > 0 ? 'Gastou ' . Formatador::formatarMoeda($gasto) . ' em ' . $nomeDoMes : null, $tetos['atuais'][$id] ?? null, $parte);
};
$emUso = fn(Categoria $categoria): bool => ($tetos['gastos'][$categoria->id] ?? 0) > 0 || isset($tetos['atuais'][$categoria->id])
    || isset($tetos['erros']['tetos'][$categoria->id]) || !in_array($tetos['digitados']['tetos'][$categoria->id] ?? '', ['', null], true);
?>
<p class="formulario__ajuda"><?= h("Quanto você quer gastar, no máximo, por mês. Vale de $nomeDoMes em diante, até você mudar. Só entra o que varia: contas fixas e assinaturas ficam de fora. O teto da categoria inteira soma todas as partes dela; vazio é sem teto.") ?></p>
<?php if ($tetos['faturas'] !== []) : ?>
    <div class="tetos__grupo">
        <?php foreach ($tetos['faturas'] as $fatura) : ?>
            <?= $linha(
                'faturas',
                (int)$fatura['cartao']->id,
                'Fatura do ' . $fatura['cartao']->conta?->nome,
                'A de ' . Formatador::nomeDoMes($fatura['mes']) . ' já tem ' . Formatador::formatarMoeda($fatura['total']),
                $fatura['cartao']->meta_fatura_centavos,
            ) ?>
        <?php endforeach; ?>
        <p class="formulario__ajuda">O que você compra no cartão conta aqui e também no teto da categoria da compra.</p>
    </div>
<?php endif; ?>
<?php if ($tetos['investimentos'] !== []) : ?>
    <div class="tetos__grupo">
        <?php foreach ($tetos['investimentos'] as $guardar) : ?>
            <?= $linha('investimentos', $guardar['id'], 'Guardar em ' . $guardar['nome'], 'Guardou ' . Formatador::formatarMoeda($guardar['guardado']) . ' em ' . $nomeDoMes, $guardar['valor']) ?>
        <?php endforeach; ?>
        <p class="formulario__ajuda">Aqui é o contrário do teto: quanto você quer investir todo mês.</p>
    </div>
<?php endif; ?>
<?php $soltas = ''; ?>
<?php foreach ($tetos['categorias'] as $item) : ?>
    <?php
    $podem = array_filter($item['subcategorias'], fn(Categoria $sub): bool => !isset($tetos['semTeto'][$sub->id]));
    $visiveis = array_filter($podem, $emUso);
    $outras = array_udiff($podem, $visiveis, fn(Categoria $a, Categoria $b): int => $a->id <=> $b->id);
    $inteira = !isset($tetos['semTeto'][$item['categoria']->id]);
    if (!$inteira) {
        // Sem a linha da principal, cada parte diz de quem é.
        $comPrincipal = fn(Categoria $sub): string => $daCategoria($sub, false, $sub->nome . ', em ' . $item['categoria']->nome);
        $soltas .= implode('', array_map($comPrincipal, $outras));
        foreach ($visiveis as $sub) {
            echo '<div class="tetos__grupo">' . $comPrincipal($sub) . '</div>';
        }
        continue;
    }
    ?>
    <div class="tetos__grupo">
        <?= $daCategoria($item['categoria'], false) ?>
        <?php foreach ($visiveis as $sub) : ?>
            <?= $daCategoria($sub, true) ?>
        <?php endforeach; ?>
        <?php if ($outras !== []) : ?>
            <details class="tetos__outras">
                <summary><?= h('Só uma parte: ' . implode(', ', array_map(fn(Categoria $sub): string => (string)$sub->nome, $outras))) ?></summary>
                <?php foreach ($outras as $sub) : ?>
                    <?= $daCategoria($sub, true) ?>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
<?php if ($soltas !== '') : ?>
    <div class="tetos__grupo">
        <details class="tetos__outras">
            <summary>Outras partes, sem gasto no mês</summary>
            <?= $soltas ?>
        </details>
    </div>
<?php endif; ?>
