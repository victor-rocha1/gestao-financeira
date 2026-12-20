<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use InvalidArgumentException;

/**
 * O ciclo de um cartão (Arquitetura, Cartões): em que fatura cai cada compra e quando cada
 * fatura fecha e vence.
 *
 * - A fatura leva o nome do mês em que vence (Figma: a fatura de maio vence em 16 de maio).
 * - Ela fecha no mesmo mês se o dia de fechamento vem antes do vencimento; senão, no mês
 *   anterior (fecha 28, vence 5: a fatura de junho fecha em 28 de maio).
 * - Dia que o mês não tem (31, 30, 29) vale como o último dia do mês.
 * - Compra no dia do fechamento ou depois vai para a fatura seguinte.
 * - Parcelado: uma parcela por fatura, a partir da fatura da compra.
 */
final class CicloDoCartao
{
    public function __construct(private readonly int $diaFechamento, private readonly int $diaVencimento)
    {
        foreach ([$diaFechamento, $diaVencimento] as $dia) {
            if ($dia < 1 || $dia > 31) {
                throw new InvalidArgumentException('Dia do cartão fora de 1 a 31.');
            }
        }
    }

    /**
     * O mês (dia 1) da fatura em que entra uma compra feita nesta data.
     */
    public function faturaDaCompra(Date $data): Date
    {
        $mes = $data->firstOfMonth();
        while ($data->greaterThanOrEquals($this->fechamento($mes))) {
            $mes = $mes->addMonths(1);
        }

        return $mes;
    }

    /**
     * Os meses das faturas de cada parcela, da primeira à última.
     *
     * @return array<\Cake\I18n\Date>
     */
    public function faturasDasParcelas(Date $data, int $parcelas): array
    {
        $primeira = $this->faturaDaCompra($data);

        return array_map(fn(int $indice): Date => $primeira->addMonths($indice), range(0, $parcelas - 1));
    }

    /**
     * Dia em que a fatura do mês fecha.
     */
    public function fechamento(Date $mes): Date
    {
        $mes = $mes->firstOfMonth();
        $noMes = $this->diaFechamento < $this->diaVencimento ? $mes : $mes->subMonths(1);

        return self::dia($noMes, $this->diaFechamento);
    }

    /**
     * Dia em que a fatura do mês vence.
     */
    public function vencimento(Date $mes): Date
    {
        return self::dia($mes->firstOfMonth(), $this->diaVencimento);
    }

    private static function dia(Date $mes, int $dia): Date
    {
        return $mes->day(min($dia, $mes->lastOfMonth()->day));
    }
}
