<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Os tipos de conta do checklist do mês (HU-31; coluna recorrencias.tipo). Cada um se marca
 * sozinho por um registro diferente: o gasto do mês, o pagamento da fatura ou o aporte.
 */
enum TipoRecorrencia: string
{
    case ContaFixa = 'conta_fixa';
    case Fatura = 'fatura';
    case Aplicacao = 'aplicacao';
    case Assinatura = 'assinatura';

    /**
     * Nome no cadastro.
     */
    public function rotulo(): string
    {
        return match ($this) {
            self::ContaFixa => 'Conta do mês',
            self::Fatura => 'Fatura do cartão',
            self::Aplicacao => 'Guardar dinheiro',
            self::Assinatura => 'Assinatura',
        };
    }

    /**
     * A ajuda embaixo do nome, na escolha do tipo.
     */
    public function ajuda(): string
    {
        return match ($this) {
            self::ContaFixa => 'Você paga: aluguel, luz, internet',
            self::Fatura => 'O pagamento do cartão, todo mês',
            self::Aplicacao => 'O que você aplica todo mês num investimento',
            self::Assinatura => 'Cobrada sozinha: filmes, música, aplicativos',
        };
    }

    /**
     * Se o item tem a caixa de marcar no Início. A assinatura só mostra se foi cobrada.
     */
    public function temCaixa(): bool
    {
        return $this !== self::Assinatura;
    }
}
