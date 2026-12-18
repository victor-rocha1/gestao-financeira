<?php

/**
 * Rotas do sistema.
 *
 * As rotas nascem com as histórias que as usarem. Não usar fallbacks():
 * ele abriria qualquer controller pelo endereço, sem passar pela revisão.
 * Os perfis aparecem no endereço (/pessoal/... e /vr/...), pelas rotas dos plugins.
 */
use Cake\Core\Configure;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    // Entrada: abre o último perfil usado no aparelho. As telas de cada perfil ficam
    // nas rotas dos plugins Victor (/pessoal) e VR (/vr).
    $routes->get('/', ['controller' => 'Entrada', 'action' => 'index']);

    // Entrada com o Google (HU-01): as únicas rotas que abrem sem login.
    $routes->get('/entrar', ['controller' => 'Entrada', 'action' => 'entrar']);
    $routes->post('/entrar/google', ['controller' => 'Entrada', 'action' => 'google']);
    $routes->get('/entrar/google/retorno', ['controller' => 'Entrada', 'action' => 'retorno']);

    // Conferência dos componentes com o Figma: só no computador, com debug ligado.
    if (Configure::read('debug')) {
        $routes->get('/conferencia', ['controller' => 'Conferencia', 'action' => 'index']);
    }
};
