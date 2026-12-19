<?php
/**
 * Tela de entrada (Figma Co-entrar e Ce-entrar). Não mostra valor, nome nem e-mail.
 *
 * @var \App\View\AppView $this
 * @var string $voltar Link interno pedido antes do login ('/' quando não houve)
 * @var bool $erro Verdadeiro quando a ida ao Google falhou
 * @var string|null $aviso Motivo de não ter entrado: conta_recusada ou sessao_encerrada (HU-02)
 * @var array{url: string, campos: array<string, int|string>}|null $link Confirmação do link de
 *   emergência (HU-06): no lugar do Google, o botão "Entrar". O endereço vem do controller.
 */
use Cake\Core\Configure;

$this->assign('title', 'Entrar');
$erro ??= false;
$aviso ??= null;
$link ??= null;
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
                <p class="entrada__texto"><?= $link === null ? 'Use a sua conta Google.' : 'Confirme para entrar.' ?></p>
            </div>
            <?php if ($erro) : ?>
                <?= $this->element('aviso_fixo', [
                    'tipo' => 'erro',
                    'titulo' => 'Não foi possível entrar',
                    'texto' => 'Tente de novo em instantes.',
                ]) ?>
            <?php elseif ($aviso === 'conta_recusada') : ?>
                <?= $this->element('aviso_fixo', [
                    'tipo' => 'erro',
                    'titulo' => 'Esta conta não tem acesso',
                    'texto' => 'Entre com a conta autorizada.',
                ]) ?>
            <?php elseif ($aviso === 'sessao_encerrada') : ?>
                <?= $this->element('aviso_fixo', [
                    'tipo' => 'info',
                    'titulo' => 'Sua sessão terminou',
                    'texto' => 'Entre de novo para continuar.',
                ]) ?>
            <?php endif; ?>
            <?php if ($link !== null) : ?>
                <?= $this->Form->create(null, ['url' => $link['url'], 'class' => 'entrada__formulario']) ?>
                <?php foreach ($link['campos'] as $nome => $valor) : ?>
                    <?= $this->Form->hidden($nome, ['value' => $valor]) ?>
                <?php endforeach; ?>
                <?= $this->element('botao', ['tipo' => 'submit', 'texto' => 'Entrar']) ?>
                <?= $this->Form->end() ?>
            <?php else : ?>
            <?= $this->Form->create(null, ['url' => '/entrar/google', 'class' => 'entrada__formulario']) ?>
            <?php if ($voltar !== '/') : ?>
                <?= $this->Form->hidden('redirect', ['value' => $voltar]) ?>
            <?php endif; ?>
            <?= $this->element('botao', [
                'variacao' => 'secundario',
                'tipo' => 'submit',
                'imagem' => 'img/google.svg',
                'texto' => $erro ? 'Tente de novo' : 'Entrar com o Google',
            ]) ?>
            <?= $this->Form->end() ?>
            <?php endif; ?>
            <?php if ($aviso !== 'conta_recusada') : ?>
                <p class="entrada__rodape">Só a conta autorizada tem acesso.</p>
            <?php endif; ?>
        </section>
    </main>
</div>
