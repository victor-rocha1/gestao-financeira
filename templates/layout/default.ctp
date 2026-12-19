<?php
/**
 * Layout base das telas. CSS e JavaScript vêm do Vite (npm run build).
 *
 * @var \App\View\AppView $this
 */
use Cake\Core\Configure;
use Cake\Core\Plugin;

// Tema do perfil aberto: o plugin da tela traz o seu webroot/css/tema.css (cor do menu).
$plugin = $this->request->getParam('plugin');
$temTema = $plugin && Plugin::isLoaded($plugin)
    && is_file(Plugin::path($plugin) . 'webroot' . DS . 'css' . DS . 'tema.css');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h(Configure::read('identidade.sistema')) ?></title>
    <?= $this->Vite->recursos(['resources/css/app.css', 'resources/js/app.js']) ?>
    <?= $temTema ? $this->Html->css($plugin . '.tema') : '' ?>
    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
</head>
<body class="bg-fundo text-texto">
    <div class="avisos" aria-live="polite"><?= $this->Flash->render() ?></div>
    <?= $this->fetch('content') ?>
    <?= $this->fetch('script') ?>
</body>
</html>
