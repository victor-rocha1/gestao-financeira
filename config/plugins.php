<?php
/**
 * Plugins carregados pela aplicação.
 *
 * Opções: onlyDebug, onlyCli e optional.
 * Ver https://book.cakephp.org/5/en/plugins.html#loading-plugins-via-configuration-array
 */
return [
    'Bake' => ['onlyCli' => true, 'optional' => true],
    'Migrations' => ['onlyCli' => true],
    'Authentication' => [],

    // Módulos do sistema (Arquitetura, seção 3).
    'Financeiro' => [],
    'Victor' => [],
    'VR' => [],
];
