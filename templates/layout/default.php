<?php
/**
 * Layout base das telas. CSS e JavaScript vêm do Vite (npm run build).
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
    <title><?= h(Configure::read('identidade.sistema')) ?></title>
    <?= $this->Vite->recursos(['resources/css/app.css', 'resources/js/app.js']) ?>
    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
</head>
<body class="bg-fundo text-texto">
    <?= $this->Flash->render() ?>
    <?= $this->fetch('content') ?>
    <?= $this->fetch('script') ?>
</body>
</html>
