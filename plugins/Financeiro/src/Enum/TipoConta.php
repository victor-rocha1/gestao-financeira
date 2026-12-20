<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Os tipos de conta (Banco de dados, coluna contas.tipo).
 */
enum TipoConta: string
{
    case Banco = 'banco';
    case Carteira = 'carteira';
    case Cartao = 'cartao';
    case Investimento = 'investimento';
    case Pessoa = 'pessoa';
    case Socio = 'socio';
    case PatrimonioInicial = 'patrimonio_inicial';

    /**
     * Os que a tela Contas bancárias cadastra (HU-07). Cartão e investimento chegam nos MVPs deles.
     *
     * @return array<self>
     */
    public static function cadastraveis(): array
    {
        return [self::Banco, self::Carteira, self::Pessoa];
    }

    /**
     * Os que guardam dinheiro e aparecem na lista de contas: banco e carteira.
     *
     * @return array<self>
     */
    public static function comSaldo(): array
    {
        return [self::Banco, self::Carteira];
    }

    /**
     * Nome no formulário.
     */
    public function rotulo(): string
    {
        return match ($this) {
            self::Banco => 'Banco',
            self::Carteira => 'Carteira',
            self::Cartao => 'Cartão',
            self::Investimento => 'Investimento',
            self::Pessoa => 'Pessoa',
            self::Socio => 'Sócio',
            self::PatrimonioInicial => 'Patrimônio inicial',
        };
    }
}
