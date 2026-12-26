<?php
/**
 * Telas dos perfis (HU-04): o menu do plugin aberto e a página com o título no topo.
 * Estende o layout base (cabeça, CSS, JavaScript e tema do perfil).
 *
 * O controller passa `titulo` (nome da tela) e `secao` (item aceso no menu). A tela pode
 * passar `subtitulo` (texto embaixo do título), `voltar` (endereço do botão de voltar antes do
 * título, Figma: Fatura Inter) e o bloco `acoes` (botões da tela, à direita no computador e
 * embaixo do título, de ponta a ponta, no celular).
 * O menu de cada plugin está no element `menu` dele, achado pelo nome do plugin.
 *
 * Troca de perfil (HU-03): os perfis vêm de `identidade.perfis`, pelo código do endereço.
 * O outro perfil leva à mesma seção do outro lado, ou ao Início dele (EnderecoNoOutroPerfil);
 * o perfil aberto só fecha o popup. A bolinha do menu abre o popup e, sem JavaScript, leva
 * direto ao outro perfil.
 *
 * @var \App\View\AppView $this
 */
use Cake\Core\Configure;
use Financeiro\Service\EnderecoNoOutroPerfil;

$this->extend('default');

$aberto = (string)$this->request->getParam('perfil');
$caminho = $this->request->getPath();
$endereco = new EnderecoNoOutroPerfil();
$perfis = [];
$trocarPerfil = '/' . $aberto;
foreach ((array)Configure::read('identidade.perfis') as $codigo => $perfil) {
    $estaAberto = $codigo === $aberto;
    $url = $estaAberto ? '/' . $codigo : $endereco->para($caminho, $aberto, (string)$codigo);
    $perfis[] = $perfil + ['url' => $url, 'aberto' => $estaAberto];
    if (!$estaAberto) {
        $trocarPerfil = $url;
    }
}
?>
<?= $this->element($this->getPlugin() . '.navegacao/menu', [
    'secao' => (string)$this->get('secao'),
    'trocarPerfil' => $trocarPerfil,
    'escolherPerfil' => 'escolher-perfil',
]) ?>
<?= $this->element('Financeiro.navegacao/escolher_perfil', ['id' => 'escolher-perfil', 'perfis' => $perfis]) ?>
<main class="pagina">
    <header class="topo">
        <?php if ($this->get('voltar')) : ?>
        <a class="topo__voltar" href="<?= $this->Url->build($this->get('voltar')) ?>" aria-label="Voltar"><?= $this->element('icone', ['nome' => 'caret-left']) ?></a>
        <?php endif; ?>
        <div class="topo__nome">
            <h1 class="topo__titulo"><?= h($this->get('titulo')) ?></h1>
            <?php if ($this->get('subtitulo')) : ?>
            <p class="topo__subtitulo"><?= h($this->get('subtitulo')) ?></p>
            <?php endif; ?>
        </div>
        <?php if ($this->fetch('acoes') !== '') : ?>
        <div class="topo__acoes"><?= $this->fetch('acoes') ?></div>
        <?php endif; ?>
        <?= $this->fetch('topo') ?>
    </header>
    <?= $this->fetch('content') ?>
</main>
