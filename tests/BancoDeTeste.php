<?php
declare(strict_types=1);

namespace App\Test;

use Cake\Database\Driver\Mysql;
use RuntimeException;

/**
 * Trava dos testes: só rodam no banco gestao_financeira_teste, no MariaDB (driver Mysql).
 */
final class BancoDeTeste
{
    public const NOME = 'gestao_financeira_teste';

    /**
     * Lança exceção se o banco informado não for o de teste, ou se o driver não for o Mysql.
     *
     * @param string|null $banco Nome do banco da conexão de teste.
     * @param string|null $driver Classe do driver da conexão de teste.
     * @return void
     */
    public static function garantir(?string $banco, ?string $driver = null): void
    {
        if ($driver !== null && $driver !== Mysql::class) {
            throw new RuntimeException('A conexão de teste precisa do driver Mysql (MariaDB).');
        }
        if ($banco !== self::NOME) {
            throw new RuntimeException(sprintf(
                'Os testes só rodam no banco %s, mas a conexão de teste aponta para "%s".',
                self::NOME,
                (string)$banco,
            ));
        }
    }
}
