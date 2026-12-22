<?php
declare(strict_types=1);

namespace VR\Controller;

use Financeiro\Controller\TelaDeContasFixas;

/**
 * Contas fixas da empresa (HU-33 F6): o que aparece nos Pagamentos todo mês. A lógica é a do trait TelaDeContasFixas, a mesma nos dois perfis.
 */
class ContasFixasController extends AppController
{
    use TelaDeContasFixas;
}
