<?php
declare(strict_types=1);

namespace Financeiro;

use Cake\Core\BasePlugin;

/**
 * Regras comuns aos dois perfis: lançamentos, saldos, cartões, faturas e contas a pagar.
 * Não conhece os perfis (Victor e VR): o que servir aos dois vira componente aqui.
 *
 * As rotas nascem com as histórias que as usarem.
 */
class FinanceiroPlugin extends BasePlugin
{
}
