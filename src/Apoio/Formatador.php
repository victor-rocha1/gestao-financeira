<?php
declare(strict_types=1);

namespace App\Apoio;

use Cake\I18n\Date;
use InvalidArgumentException;

/**
 * Formatação para as telas: dinheiro em centavos (sem float) e datas por extenso.
 */
final class Formatador
{
    private const MESES = [
        1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    /**
     * Dias da semana como o Figma escreve (0 = domingo).
     */
    private const SEMANA = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];

    /**
     * Centavos em reais: 916100 vira "R$ 9.161,00"; negativo, "-R$ 1,00".
     *
     * @param mixed $centavos Inteiro. Float é recusado (Arquitetura, regra 2).
     * @throws \InvalidArgumentException Valor que não é inteiro.
     */
    public static function formatarMoeda(mixed $centavos): string
    {
        if (!is_int($centavos)) {
            throw new InvalidArgumentException('Dinheiro só em centavos inteiros.');
        }
        // Como texto, para o menor inteiro (que não tem positivo) também funcionar.
        $digitos = ltrim((string)$centavos, '-');
        $digitos = str_pad($digitos, 3, '0', STR_PAD_LEFT);
        $reais = substr($digitos, 0, -2);
        $resto = substr($digitos, -2);
        $reais = strrev(implode('.', str_split(strrev($reais), 3)));

        return ($centavos < 0 ? '-' : '') . 'R$ ' . $reais . ',' . $resto;
    }

    /**
     * O valor com o sinal separado, como nas telas: "− R$ 1,00" e, com `$mais`, "+ R$ 1,00".
     */
    public static function formatarComSinal(int $centavos, bool $mais = false): string
    {
        return ($centavos < 0 ? '− ' : ($mais ? '+ ' : '')) . self::formatarMoeda(abs($centavos));
    }

    /**
     * Centavos no formato de um campo de valor, sem o "R$": 150000 vira "1.500,00".
     */
    public static function formatarCampo(int $centavos): string
    {
        return str_replace(['R$', "\u{a0}", ' '], '', self::formatarMoeda($centavos));
    }

    /**
     * Dia e mês por extenso: "12 de maio".
     */
    public static function formatarData(Date $data): string
    {
        return $data->day . ' de ' . self::MESES[$data->month];
    }

    /**
     * O dia com a semana, como nos grupos de Movimentações: "12 de maio, quarta".
     */
    public static function formatarDia(Date $data): string
    {
        return self::formatarData($data) . ', ' . self::SEMANA[$data->dayOfWeek % 7];
    }

    /**
     * Só o nome do mês, em minúsculas: "maio".
     */
    public static function nomeDoMes(Date $data): string
    {
        return self::MESES[$data->month];
    }

    /**
     * O mês com o ano: "Maio de 2027".
     */
    public static function formatarMes(int $ano, int $mes): string
    {
        return mb_convert_case(self::MESES[$mes], MB_CASE_TITLE) . ' de ' . $ano;
    }
}
