<?php

/**
 * Rotas do sistema.
 *
 * As rotas nascem com as histórias que as usarem. Não usar fallbacks():
 * ele abriria qualquer controller pelo endereço, sem passar pela revisão.
 * Os perfis aparecem no endereço (/pessoal/... e /vr/...), pelas rotas dos plugins.
 */
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);
};
