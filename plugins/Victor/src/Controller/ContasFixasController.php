<?php
declare(strict_types=1);

namespace Victor\Controller;

use Financeiro\Controller\TelaDeContasFixas;

/**
 * Contas fixas e assinaturas do checklist do mês, no perfil Pessoal (HU-31). A lógica é a do trait TelaDeContasFixas, a mesma nos dois perfis.
 */
class ContasFixasController extends AppController
{
    use TelaDeContasFixas;
}
