<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Os bancos com arte e cores próprias (Banco de dados, coluna contas.banco). Outro banco fica
 * vazio e usa a cor neutra, que não lembra nenhum banco.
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
     * Cor da parte "seu" na barra dividida (Financeiro.barra_dividida). Outro banco: a neutra.
     */
    public static function cor(?string $banco): string
    {
        return match (self::tryFrom((string)$banco)) {
            self::Inter => 'inter',
            self::Bradesco => 'bradesco',
            null => 'neutro',
        };
    }

    /**
     * A imagem do cartão do banco, a partir do webroot (Financeiro.arte_cartao). Outro banco: nenhuma.
     */
    public static function imagem(?string $banco): ?string
    {
        return match (self::tryFrom((string)$banco)) {
            self::Inter => 'img/cartoes/inter.webp',
            self::Bradesco => 'img/cartoes/bradesco.webp',
            null => null,
        };
    }

    /**
     * O banco que o nome de uma conta ou de um cartão diz ("Cartão do Inter"), pela palavra
     * inteira. Nulo quando não diz nenhum ou diz mais de um.
     */
    public static function doNome(string $nome): ?self
    {
        $ditos = array_values(array_filter(
            self::cases(),
            fn(self $banco): bool => preg_match('/(?<!\pL)' . $banco->value . '(?!\pL)/iu', $nome) === 1,
        ));

        return count($ditos) === 1 ? $ditos[0] : null;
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
