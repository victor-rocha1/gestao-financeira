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

    /**
     * O enésimo dia útil do mês: de segunda a sexta, sem os feriados nacionais (Arquitetura,
     * "Dinheiro livre"). Em junho de 2027, o 5º é o dia 7.
     */
    public static function diaUtil(Date $mes, int $enesimo): Date
    {
        $dia = $mes->firstOfMonth();
        $contados = 0;
        while (true) {
            if ((int)$dia->format('N') <= 5 && !self::feriado($dia)) {
                $contados++;
                if ($contados >= $enesimo) {
                    return $dia;
                }
            }
            $dia = $dia->addDays(1);
        }
    }

    /**
     * Feriado nacional: as datas fixas e a Sexta-feira Santa (dois dias antes da Páscoa).
     */
    public static function feriado(Date $dia): bool
    {
        if (in_array($dia->format('m-d'), ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'], true)) {
            return true;
        }

        return $dia->equals(self::pascoa($dia->year)->subDays(2));
    }

    /**
     * O domingo de Páscoa do ano (calendário gregoriano, algoritmo de Meeus).
     */
    private static function pascoa(int $ano): Date
    {
        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $soma = $h + $l - 7 * $m + 114;

        return Date::create($ano, intdiv($soma, 31), $soma % 31 + 1);
    }
}
