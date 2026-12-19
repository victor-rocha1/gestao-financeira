<?php
declare(strict_types=1);

/**
 * Rotas do perfil da empresa, todas em /vr. O parâmetro `perfil` leva o código que o
 * PerfilDoEnderecoMiddleware confere antes de abrir a tela.
 */
use Cake\Routing\RouteBuilder;
use VR\Controller\SecoesController;

return function (RouteBuilder $routes): void {
    $routes->plugin('VR', ['path' => '/vr'], function (RouteBuilder $rotas): void {
        $rotas->get('/', ['controller' => 'Inicio', 'action' => 'index', 'perfil' => 'vr']);
        $rotas->get('/menu', ['controller' => 'Secoes', 'action' => 'menu', 'perfil' => 'vr']);
        $rotas->get('/configuracoes', ['controller' => 'Configuracoes', 'action' => 'index', 'perfil' => 'vr']);
        // Seções que ainda mostram "Em breve": cada história troca a sua pela tela de verdade.
        foreach (array_keys(SecoesController::SECOES) as $secao) {
            $rotas->get('/' . $secao, ['controller' => 'Secoes', 'action' => 'emBreve', 'perfil' => 'vr', 'secao' => $secao]);
        }
    });
};
