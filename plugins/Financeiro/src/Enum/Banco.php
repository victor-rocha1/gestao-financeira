<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Os bancos com arte e cores próprias (Banco de dados, coluna contas.banco). Outro banco fica
 * vazio e usa a cor principal.
 */
enum Banco: string
{
    case Inter = 'inter';
    case Bradesco = 'bradesco';

    /**
     * Nome no formulário.
     */
    public function rotulo(): string
    {
        return match ($this) {
            self::Inter => 'Inter',
            self::Bradesco => 'Bradesco',
        };
    }

    /**
     * Cor da parte "seu" na barra dividida (Financeiro.barra_dividida). Outro banco: a principal.
     */
    public static function cor(?string $banco): string
    {
        return match (self::tryFrom((string)$banco)) {
            self::Inter => 'inter',
            self::Bradesco => 'bradesco',
            null => 'principal',
        };
    }

    /**
     * Para os selects: valor => nome.
     *
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        $opcoes = [];
        foreach (self::cases() as $banco) {
            $opcoes[$banco->value] = $banco->rotulo();
        }

        return $opcoes;
    }
}
