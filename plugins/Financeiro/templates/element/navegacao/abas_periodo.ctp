<?php
/**
 * O período da tela (Figma: Co-relatórios e Co-relatórios-ano): a aba do mês, com o nome dele, a
 * do ano todo e o select para trocar de mês ou de ano. Em Relatórios e Investimentos. Vai dentro
 * de um `x-data="filtros"`, que envia o select ao trocar; sem JavaScript, há o botão.
 *
 * @var \App\View\AppView $this
 * @var string $enderecoDoMes Recebe ?mes=AAAA-MM.
 * @var string $enderecoDoAno Recebe ?ano=AAAA.
 * @var \Cake\I18n\Date $mes O mês da primeira aba.
 * @var bool $noAno Se a aba aberta é a do ano.
 * @var array<string, string> $opcoes Os meses ou os anos para escolher. Com um ano só, sem select.
 */
use App\Apoio\Formatador;

$abas = [
    ['rotulo' => mb_convert_case(Formatador::nomeDoMes($mes), MB_CASE_TITLE), 'url' => $enderecoDoMes . '?mes=' . $mes->format('Y-m'), 'atual' => !$noAno],
    ['rotulo' => 'Ano todo', 'url' => $enderecoDoAno . '?ano=' . $mes->year, 'atual' => $noAno],
];
?>
<nav class="abas abas--relatorios" aria-label="Período">
    <?php foreach ($abas as $aba) : ?>
        <a class="abas__aba" href="<?= h($aba['url']) ?>"<?= $aba['atual'] ? ' aria-current="page"' : '' ?>><span class="abas__rotulo"><?= h($aba['rotulo']) ?></span></a>
    <?php endforeach; ?>
</nav>
<?php if (!$noAno || count($opcoes) > 1) : ?>
    <?= $this->Form->create(null, ['type' => 'get', 'url' => $noAno ? $enderecoDoAno : $enderecoDoMes, 'class' => 'filtros extrato__filtros', 'x-on:change' => 'enviar']) ?>
        <?= $this->Form->control($noAno ? 'ano' : 'mes', [
            'type' => 'select',
            'label' => $noAno ? 'Ano' : 'Mês',
            'options' => $opcoes,
            'value' => $noAno ? (string)$mes->year : $mes->format('Y-m'),
            'required' => false,
        ]) ?>
        <button type="submit" class="botao botao--secundario filtros__enviar"><?= $noAno ? 'Ver ano' : 'Ver mês' ?></button>
    <?= $this->Form->end() ?>
<?php endif; ?>
