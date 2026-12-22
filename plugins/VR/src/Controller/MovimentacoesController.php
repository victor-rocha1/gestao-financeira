<?php
declare(strict_types=1);

namespace VR\Controller;

use Cake\I18n\Date;
use Financeiro\Controller\TelaDeMovimentacoes;

/**
 * Movimentações da empresa (HU-33 F5), como no Pessoal (trait TelaDeMovimentacoes). A compra no
 * cartão se corrige na tela Faturas.
 */
class MovimentacoesController extends AppController
{
    use TelaDeMovimentacoes;

    protected function enderecoDaCompra(int $cartao, Date $mes, int $lancamento): string
    {
        return '/vr/faturas';
    }
}
