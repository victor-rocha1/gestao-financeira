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
    // Link de emergência (HU-06): só nasce do comando bin/cake usuario link_entrada, por SSH.
    // Abrir (GET, ou HEAD da prévia de link) só confere e pede confirmação; entrar é o POST.
    $routes->connect('/entrar/link', ['controller' => 'Entrada', 'action' => 'link'])->setMethods(['GET', 'HEAD']);
    $routes->post('/entrar/link', ['controller' => 'Entrada', 'action' => 'usarLink']);

    // Sair (HU-05): só por POST, com o token do CSRF. Um link GET deixaria qualquer
    // página derrubar a sessão. A sessão é da pessoa, então fica fora dos perfis.
    $routes->post('/sair', ['controller' => 'Saida', 'action' => 'sair']);
    $routes->post('/sair-de-todos', ['controller' => 'Saida', 'action' => 'sairDeTodos']);

    // Conferência dos componentes com o Figma: só no computador, com debug ligado.
    if (Configure::read('debug')) {
        $routes->get('/conferencia', ['controller' => 'Conferencia', 'action' => 'index']);
    }
};
