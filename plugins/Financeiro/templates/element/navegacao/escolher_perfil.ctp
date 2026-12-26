<?php
/**
 * Popup "Qual perfil abrir?" (Figma: Co-trocar-perfil e Ce-trocar-perfil), no modal em vidro.
 * Abre pela bolinha do perfil (Financeiro.menu). Não conhece nenhum perfil: recebe a lista
 * pronta, com o destino de cada um.
 *
 * @var \App\View\AppView $this
 * @var string $id Id do <dialog>, o mesmo do data-modal de quem abre
 * @var array<array{nome: string, imagem: string|null, descricao: string, url: string, aberto: bool}> $perfis
 *   No perfil aberto, o cartão só fecha o popup (fica onde está). O aria-current é "true",
 *   não "page": o link leva ao Início do perfil, que pode não ser a página aberta.
 */
ob_start();
?>
<div class="escolher-perfil">
    <?php foreach ($perfis as $perfil) :
        $aberto = !empty($perfil['aberto']);
        ?>
        <a class="escolher-perfil__cartao<?= $aberto ? ' escolher-perfil__cartao--aberto' : '' ?>" href="<?= $this->Url->build($perfil['url']) ?>"<?= $aberto ? ' aria-current="true" x-on:click.prevent="fechar"' : '' ?>>
            <?= $this->element('Financeiro.navegacao/bolinha_perfil', ['nome' => $perfil['nome'], 'imagem' => $perfil['imagem'] ?? null, 'decorativa' => true]) ?>
            <span class="escolher-perfil__texto">
                <span class="escolher-perfil__nome"><?= h($perfil['nome']) ?></span>
                <span class="escolher-perfil__descricao"><?= $aberto ? 'Aberto agora' : h($perfil['descricao']) ?></span>
            </span>
        </a>
    <?php endforeach; ?>
</div>
<?php
echo $this->element('modal', [
    'id' => $id,
    'titulo' => 'Qual perfil abrir?',
    'vidro' => true,
    'conteudo' => (string)ob_get_clean(),
]);
