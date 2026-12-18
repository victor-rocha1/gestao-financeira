<?php
declare(strict_types=1);

/**
 * Rotas do perfil da empresa, todas em /vr. O parâmetro `perfil` leva o código que o
 * PerfilDoEnderecoMiddleware confere antes de abrir a tela.
 */
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->plugin('VR', ['path' => '/vr'], function (RouteBuilder $rotas): void {
        $rotas->get('/', ['controller' => 'Inicio', 'action' => 'index', 'perfil' => 'vr']);
    });
};
