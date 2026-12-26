<?php
/**
 * Menu (Figma: Co-dashboard e Ce-dashboard). Um desenho para os três tamanhos:
 * - computador: menu lateral em vidro, com o perfil no topo;
 * - tablet: o mesmo menu vira a faixa de ícones (só CSS);
 * - celular: a barra de baixo em vidro, com o botão Lançar redondo ao lado.
 *
 * Não conhece nenhum perfil: o plugin aberto passa os itens (element `menu` de cada plugin).
 * Também põe no bloco `topo` o botão Lançar (computador e tablet) e a bolinha que troca
 * de perfil (celular); o layout `perfil` mostra esse bloco ao lado do título. Uma tela com a
 * ação principal dela no topo (Atualizar saldo, em Investimentos) tira o Lançar de lá com a
 * variável de view `lancarNoTopo` = false; na barra do celular ele continua.
 *
 * @var \App\View\AppView $this
 * @var array{nome: string, imagem?: string|null} $perfil Perfil aberto
 * @var string $trocarPerfil Link de "Trocar perfil": o outro perfil, para quando não há JavaScript
 * @var string $escolherPerfil Id do popup "Qual perfil abrir?" (Financeiro.escolher_perfil), que a bolinha abre
 * @var array<array{texto: string, icone: string, url: string, secao: string}> $lateral
 * @var array<array{texto: string, icone: string, url: string, secao: string}> $barra Itens da barra; o "Menu" entra no fim
 * @var string $menu Link da tela "Menu" do celular
 * @var string|null $lancar Link do botão Lançar. Vazio: sem Lançar e sem a barra do celular (o perfil
 *   que ainda não começou, HU-33); a bolinha continua.
 * @var string $secao Seção aberta
 */
$secao ??= '';
$lancar ??= null;
// Na barra, o "Menu" fica aceso na própria tela e nas seções que só estão nele.
$secoesDaBarra = array_column($barra, 'secao');
$menuAtivo = $secao === 'menu' || ($secao !== 'lancar' && !in_array($secao, $secoesDaBarra, true));
$abas = $barra;
$abas[] = ['texto' => 'Menu', 'icone' => 'list', 'url' => $menu, 'secao' => 'menu'];
// A bolinha é decorativa: o nome do perfil já está escrito ao lado ou no aria-label do link.
$bolinha = ['nome' => $perfil['nome'], 'imagem' => $perfil['imagem'] ?? null, 'decorativa' => true];
// Com o Alpine, a bolinha abre o popup; sem ele, o link leva direto ao outro perfil.
$abrePopup = ' aria-haspopup="dialog" x-data="modal" data-modal="' . h($escolherPerfil) . '" x-on:click="abrir"';
?>
<aside class="menu-lateral vidro-menu">
    <a class="menu-lateral__perfil" href="<?= $this->Url->build($trocarPerfil) ?>" data-texto="Trocar perfil"<?= $abrePopup ?>>
        <?= $this->element('Financeiro.navegacao/bolinha_perfil', $bolinha) ?>
        <span class="menu-lateral__nome">
            <span class="menu-lateral__perfil-nome"><?= h($perfil['nome']) ?></span>
            <span class="menu-lateral__trocar">Trocar perfil</span>
        </span>
    </a>
    <nav class="menu-lateral__itens" aria-label="Menu">
        <?php foreach ($lateral as $item) : ?>
            <?= $this->element('menu_item', [
                'texto' => $item['texto'],
                'icone' => $item['icone'],
                'url' => $item['url'],
                'ativo' => $item['secao'] === $secao,
            ]) ?>
        <?php endforeach; ?>
    </nav>
</aside>

<?php if ($lancar !== null) : ?>
<div class="barra-inferior" x-data="barra">
    <nav class="barra vidro-barra" aria-label="Menu">
        <?php foreach ($abas as $aba) :
            $ativa = $aba['secao'] === 'menu' ? $menuAtivo : $aba['secao'] === $secao;
            ?>
            <a class="barra__aba<?= $ativa ? ' barra__aba--ativa' : '' ?>" href="<?= $this->Url->build($aba['url']) ?>"<?= $ativa ? ' aria-current="page"' : '' ?>>
                <?= $this->element('icone', ['nome' => $aba['icone'], 'preenchido' => $ativa]) ?>
                <span class="barra__texto"><?= h($aba['texto']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <a class="barra__lancar vidro-lancar" href="<?= $this->Url->build($lancar) ?>" aria-label="Lançar">
        <?= $this->element('icone', ['nome' => 'plus']) ?>
    </a>
</div>
<?php endif; ?>

<?php $this->start('topo'); ?>
<?php if ($lancar !== null && $this->get('lancarNoTopo', true) !== false) : ?>
<span class="topo__lancar"><?= $this->element('botao', ['texto' => 'Lançar', 'icone' => 'plus', 'url' => $lancar]) ?></span>
<?php endif; ?>
<a class="topo__perfil" href="<?= $this->Url->build($trocarPerfil) ?>" aria-label="Trocar perfil: <?= h($perfil['nome']) ?>"<?= $abrePopup ?>>
    <?= $this->element('Financeiro.navegacao/bolinha_perfil', $bolinha) ?>
</a>
<?php $this->end(); ?>
