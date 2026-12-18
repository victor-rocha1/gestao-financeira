<?php
declare(strict_types=1);

/**
 * Rotas do perfil Pessoal, todas em /pessoal. O parâmetro `perfil` leva o código que o
 * PerfilDoEnderecoMiddleware confere antes de abrir a tela.
 */
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->plugin('Victor', ['path' => '/pessoal'], function (RouteBuilder $rotas): void {
        $rotas->get('/', ['controller' => 'Inicio', 'action' => 'index', 'perfil' => 'pessoal']);
    });
};
