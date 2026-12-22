<?php
declare(strict_types=1);

namespace Victor\Controller;

use Financeiro\Controller\TelaDeLancar;

/**
 * Lançar gasto (HU-09), com conta ou cartão de crédito (HU-16), e o Desfazer do aviso, no
 * perfil Pessoal. A lógica é a do trait TelaDeLancar, a mesma da empresa.
 */
class LancamentosController extends AppController
{
    use TelaDeLancar;
}
