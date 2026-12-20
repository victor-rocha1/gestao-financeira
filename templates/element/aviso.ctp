<?php
/**
 * Aviso temporário (Figma: Aviso temporário). Chamado pelos elements flash/{tipo}.
 *
 * Nos Controllers: $this->Flash->sucesso('Salvo', ['params' => ['desfazer' => $url]]).
 * O Desfazer muda dados: é um formulário POST (com o token), nunca um link.
 * Some sozinho: sucesso e informação em 5 s, atenção ou com "Desfazer" em 8 s,
 * erro só ao fechar. Sem JavaScript, continua visível.
 *
 * @var \App\View\AppView $this
 * @var string $tipo sucesso, erro, atencao ou info
 * @var string $message
 * @var array $params desfazer (url) e escape (false para não escapar)
 */
$tipos = [
    'sucesso' => ['icone' => 'check-circle', 'duracao' => 5000],
    'info' => ['icone' => 'info', 'duracao' => 5000],
    'atencao' => ['icone' => 'warning', 'duracao' => 8000],
    'erro' => ['icone' => 'x-circle', 'duracao' => 0],
];
if (!isset($tipos[$tipo])) {
    throw new InvalidArgumentException("Tipo de aviso desconhecido: $tipo");
}
$desfazer = $params['desfazer'] ?? null;
// Só endereço do próprio sistema: rota (array) ou caminho que começa com uma barra só.
if (is_string($desfazer) && !preg_match('#^/(?![/\\\\])#', $desfazer)) {
    throw new InvalidArgumentException('Desfazer aceita só endereço do sistema: rota ou caminho com /.');
}
$duracao = $tipos[$tipo]['duracao'];
if ($desfazer !== null && $duracao > 0) {
    $duracao = 8000;
}
$mensagem = isset($params['escape']) && $params['escape'] === false ? $message : h($message);
?>
<?php $papel = $tipo === 'erro' ? 'alert' : 'status'; ?>
<div class="aviso aviso--<?= $tipo ?>" role="<?= $papel ?>" data-duracao="<?= $duracao ?>" x-data="aviso">
    <?= $this->element('icone', ['nome' => $tipos[$tipo]['icone'], 'preenchido' => true]) ?>
    <p class="aviso__mensagem"><?= $mensagem ?></p>
    <?php if ($desfazer !== null) : ?>
        <?= $this->Form->create(null, ['url' => $desfazer, 'class' => 'aviso__acao']) ?>
            <button type="submit" class="aviso__desfazer">Desfazer</button>
        <?= $this->Form->end() ?>
    <?php endif; ?>
    <button type="button" class="aviso__fechar" aria-label="Fechar aviso" x-on:click="fechar">
        <?= $this->element('icone', ['nome' => 'x']) ?>
    </button>
</div>
