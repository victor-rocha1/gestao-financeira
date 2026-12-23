<?php
declare(strict_types=1);

namespace Victor\Controller;

use Financeiro\Controller\TelaDePagamentos;

/**
 * Contas a pagar do perfil Pessoal (HU-34; Figma: Co-contas-a-pagar e Ce-contas-a-pagar): os
 * grupos Atrasada, Próximos 7 dias, Depois e Pagas, e o "Já paguei", pelo trait TelaDePagamentos.
 */
class ContasAPagarController extends AppController
{
    use TelaDePagamentos;

    protected function telaDePagamentos(): array
    {
        return ['lista' => '/pessoal/contas-a-pagar', 'titulo' => 'Contas a pagar', 'secao' => 'contas-a-pagar'];
    }
}
