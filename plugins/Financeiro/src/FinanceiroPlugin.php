<?php
declare(strict_types=1);

namespace Financeiro;

use Cake\Core\BasePlugin;
use Cake\Http\MiddlewareQueue;
use Financeiro\Middleware\PerfilDoEnderecoMiddleware;

/**
 * Regras comuns aos dois perfis: lançamentos, saldos, cartões, faturas e contas a pagar.
 * Não conhece os perfis (Victor e VR): o que servir aos dois vira componente aqui.
 *
 * As rotas nascem com as histórias que as usarem.
 */
class FinanceiroPlugin extends BasePlugin
{
    /**
     * O perfil do endereço entra no fim da fila, depois do roteamento e do login.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue
     * @return \Cake\Http\MiddlewareQueue
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        return $middlewareQueue->add(new PerfilDoEnderecoMiddleware());
    }
}
