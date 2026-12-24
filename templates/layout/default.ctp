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
// Preferência de Configurações (HU-37); sem login, sempre o claro.
$tema = $this->request->getAttribute('preferencias')['tema'] ?? 'claro';
?>
<!DOCTYPE html>
<html lang="pt-BR"<?= in_array($tema, ['escuro', 'sistema'], true) ? ' data-tema="' . $tema . '"' : '' ?>>
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h(Configure::read('identidade.sistema')) ?></title>
    <?php // A logo. O número muda quando a imagem muda, para o navegador não mostrar a antiga. ?>
    <?= $this->Html->meta('icon', '/favicon.ico?v=3') ?>
    <?= $this->Vite->recursos(['resources/css/app.css', 'resources/js/app.js']) ?>
    <?php // Antes do CSS e bloqueante, para a tela não piscar em claro. ?>
    <?= $tema === 'sistema' ? $this->Html->script('tema') : '' ?>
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
