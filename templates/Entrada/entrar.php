<?php
/**
 * Tela de entrada (Figma Co-entrar e Ce-entrar). Não mostra valor, nome nem e-mail.
 *
 * @var \App\View\AppView $this
 * @var string $voltar Link interno pedido antes do login ('/' quando não houve)
 */
use Cake\Core\Configure;

$this->assign('title', 'Entrar');
?>
<div class="entrada">
    <div class="entrada__marca vidro-menu">
        <img class="entrada__logo" src="<?= h($this->Url->webroot(Configure::read('identidade.empresa.logo'))) ?>"
            alt="<?= h(Configure::read('identidade.sistema')) ?>" width="176" height="71">
    </div>
    <main class="entrada__area">
        <section class="entrada__cartao" aria-labelledby="entrada-titulo">
            <div class="entrada__cabecalho">
                <h1 id="entrada-titulo" class="entrada__titulo">Entrar</h1>
                <p class="entrada__texto">Use a sua conta Google.</p>
            </div>
            <?= $this->Form->create(null, ['url' => '/entrar/google', 'class' => 'entrada__formulario']) ?>
            <?php if ($voltar !== '/') : ?>
                <?= $this->Form->hidden('redirect', ['value' => $voltar]) ?>
            <?php endif; ?>
            <?= $this->element('botao', [
                'variacao' => 'secundario',
                'tipo' => 'submit',
                'imagem' => 'img/google.svg',
                'texto' => 'Entrar com o Google',
            ]) ?>
            <?= $this->Form->end() ?>
            <p class="entrada__rodape">Só a conta autorizada tem acesso.</p>
        </section>
    </main>
</div>
