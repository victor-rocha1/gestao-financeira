<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Quando o dinheiro da aplicação pode ser resgatado (Banco de dados, coluna investimentos.resgate).
 */
enum ResgateInvestimento: string
{
    case NoDia = 'no_dia';
    case NoVencimento = 'no_vencimento';
    case Outro = 'outro';

    /**
     * Nome no formulário e nas listas.
     */
    public function rotulo(): string
    {
        return match ($this) {
            self::NoDia => 'No mesmo dia',
            self::NoVencimento => 'No vencimento',
            self::Outro => 'Outro prazo',
        };
    }

    /**
     * @return array<string, string> Valor => rótulo, para o select.
     */
    public static function opcoes(): array
    {
        $opcoes = [];
        foreach (self::cases() as $caso) {
            $opcoes[$caso->value] = $caso->rotulo();
        }

        return $opcoes;
    }
}
