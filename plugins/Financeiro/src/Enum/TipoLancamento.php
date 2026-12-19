<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Os tipos de lançamento (Banco de dados, coluna lancamentos.tipo).
 */
enum TipoLancamento: string
{
    case Gasto = 'gasto';
    case Receita = 'receita';
    case Transferencia = 'transferencia';
    case CompraCartao = 'compra_cartao';
    case PagamentoFatura = 'pagamento_fatura';
    case Reembolso = 'reembolso';
    case Estorno = 'estorno';
    case Aporte = 'aporte';
    case Resgate = 'resgate';
    case Rendimento = 'rendimento';
    case MovimentoTerceiro = 'movimento_terceiro';
    case RetiradaSocio = 'retirada_socio';
    case AporteSocio = 'aporte_socio';
    case Ajuste = 'ajuste';
    case Abertura = 'abertura';
}
