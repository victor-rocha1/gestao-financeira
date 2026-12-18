<?php
declare(strict_types=1);

namespace App;

use josegonzalez\Dotenv\Loader;

/**
 * Lê o .env do projeto (no computador e na Hostinger).
 *
 * Só preenche o que falta: uma chave que já está no ambiente (definida pelo
 * PHPUnit, pelo shell ou pelo painel da hospedagem) nunca é trocada.
 */
final class Ambiente
{
    /**
     * @param string $arquivo Caminho do arquivo. Se não existir, nada acontece.
     * @return void
     */
    public static function carregar(string $arquivo): void
    {
        if (!is_file($arquivo)) {
            return;
        }

        (new Loader([$arquivo]))
            ->parse()
            ->skipExisting()
            ->putenv()
            ->toEnv()
            ->toServer();
    }
}
