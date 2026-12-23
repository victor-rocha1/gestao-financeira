<?php
declare(strict_types=1);

namespace VR\Controller;

use Financeiro\Controller\TelaDePagamentos;

/**
 * Pagamentos da empresa (HU-33 F6; Figma: Co-vr-pagamentos e Co-vr-pagar-contabilidade), pelo
 * trait TelaDePagamentos.
 */
class PagamentosController extends AppController
{
    use TelaDePagamentos;

    protected function telaDePagamentos(): array
    {
        return ['lista' => '/vr/pagamentos', 'titulo' => 'Pagamentos', 'secao' => 'pagamentos'];
    }
}
