<?php
declare(strict_types=1);

namespace Victor\Controller;

use Financeiro\Controller\TelaDeRelatorios;

/**
 * Relatórios do perfil Pessoal (HU-29 e HU-30). A lógica é a do trait TelaDeRelatorios, a mesma
 * da empresa.
 */
class RelatoriosController extends AppController
{
    use TelaDeRelatorios;
}
