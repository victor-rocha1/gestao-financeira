<?php
declare(strict_types=1);

namespace App\Apoio;

use Cake\I18n\Date;

/**
 * Datas vindas das telas, no formato dos campos de data (AAAA-MM-DD).
 */
final class Datas
{
    /**
     * A data do texto, ou nula quando não é uma data que existe: "2027-13-01" e "2027-02-31"
     * ficam nulas, em vez de virar erro ou outro dia. Uma Date passa como está.
     */
    public static function deTexto(mixed $valor): ?Date
    {
        if ($valor instanceof Date) {
            return $valor;
        }
        if (!is_string($valor) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $partes) !== 1) {
            return null;
        }

        return checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1]) ? new Date($valor) : null;
    }
}
