<?php
declare(strict_types=1);

namespace App\Test;

use RuntimeException;

/**
 * Trava dos testes: só rodam no banco gestao_financeira_teste.
 */
final class BancoDeTeste
{
    public const NOME = 'gestao_financeira_teste';

    /**
     * Lança exceção se o banco informado não for o de teste.
     *
     * @param string|null $banco Nome do banco da conexão de teste.
     * @return void
     */
    public static function garantir(?string $banco): void
    {
        if ($banco !== self::NOME) {
            throw new RuntimeException(sprintf(
                'Os testes só rodam no banco %s, mas a conexão de teste aponta para "%s".',
                self::NOME,
                (string)$banco,
            ));
        }
    }
}
