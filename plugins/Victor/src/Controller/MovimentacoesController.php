<?php
declare(strict_types=1);

namespace Victor\Controller;

use Financeiro\Controller\TelaDeMovimentacoes;

/**
 * Movimentações do perfil Pessoal (HU-11 e HU-12). A lógica é a do trait TelaDeMovimentacoes,
 * a mesma da empresa.
 */
class MovimentacoesController extends AppController
{
    use TelaDeMovimentacoes;
}
