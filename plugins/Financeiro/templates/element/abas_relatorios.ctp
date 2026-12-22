<?php
/**
 * Abas de Relatórios (HU-29 e HU-30; Figma: Co-relatórios e Co-relatórios-ano): o mês, com o
 * nome dele, e o ano todo.
 *
 * @var \App\View\AppView $this
 * @var string $enderecoDoPerfil /pessoal ou /vr.
 * @var \Cake\I18n\Date $mes O mês da primeira aba.
 * @var bool $noAno Se a aba aberta é a do ano.
 */
use App\Apoio\Formatador;

$abas = [
    ['rotulo' => mb_convert_case(Formatador::nomeDoMes($mes), MB_CASE_TITLE), 'url' => $enderecoDoPerfil . '/relatorios?mes=' . $mes->format('Y-m'), 'atual' => !$noAno],
    ['rotulo' => 'Ano todo', 'url' => $enderecoDoPerfil . '/relatorios/ano?ano=' . $mes->year, 'atual' => $noAno],
];
?>
<nav class="abas abas--relatorios" aria-label="Período do relatório">
    <?php foreach ($abas as $aba) : ?>
        <a class="abas__aba" href="<?= h($aba['url']) ?>"<?= $aba['atual'] ? ' aria-current="page"' : '' ?>><span class="abas__rotulo"><?= h($aba['rotulo']) ?></span></a>
    <?php endforeach; ?>
</nav>
