<?php
/**
 * Layout das páginas de erro. Não depende do Vite: um erro não pode
 * esconder outro quando o build ainda não foi gerado.
 *
 * @var \App\View\AppView $this
 */
use Cake\Core\Configure;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h(Configure::read('identidade.sistema')) ?></title>
    <?php // A logo. O número muda quando a imagem muda, para o navegador não mostrar a antiga. ?>
    <?= $this->Html->meta('icon', '/favicon.ico?v=3') ?>
    <?= $this->fetch('meta') ?>
</head>
<body>
    <?= $this->Flash->render() ?>
    <?= $this->fetch('content') ?>
</body>
</html>
