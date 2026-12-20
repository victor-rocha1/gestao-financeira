<?php
declare(strict_types=1);

namespace App\Apoio;

use InvalidArgumentException;
use OverflowException;

/**
 * Dinheiro em centavos inteiros (Arquitetura, regra 2): nunca float.
 * As conversões de e para texto chegam com as telas que as usarem.
 */
final class Dinheiro
{
    /**
     * Maior valor aceito numa linha ou num total: R$ 100 bilhões. Muito acima de qualquer
     * valor real, e longe o bastante do limite do inteiro para as somas de saldo não estourarem.
     */
    public const MAXIMO_CENTAVOS = 10_000_000_000_000;

    /**
     * Soma valores em centavos. Recusa o que não for inteiro e o estouro.
     *
     * @param mixed ...$centavos
     * @throws \InvalidArgumentException Valor que não é inteiro (float, texto).
     * @throws \OverflowException Soma além do que cabe num inteiro.
     */
    public static function somar(mixed ...$centavos): int
    {
        $total = 0;
        foreach ($centavos as $valor) {
            if (!is_int($valor)) {
                throw new InvalidArgumentException('Dinheiro só em centavos inteiros.');
            }
            $soma = $total + $valor;
            if (!is_int($soma)) {
                throw new OverflowException('A soma passou do limite.');
            }
            $total = $soma;
        }

        return $total;
    }

    /**
     * Valor digitado no formato brasileiro ("1.234,56", "32,50" ou "7") em centavos.
     * Vazio se o texto não for um valor válido, for negativo ou passar do máximo.
     */
    public static function deTexto(string $texto): ?int
    {
        $texto = trim($texto);
        if (!preg_match('/^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/', $texto, $partes)) {
            return null;
        }
        $reais = str_replace('.', '', $partes[1]);
        if (strlen(ltrim($reais, '0')) > 12) {
            return null;
        }
        $centavos = (int)$reais * 100 + (int)str_pad($partes[2] ?? '0', 2, '0');

        return $centavos > self::MAXIMO_CENTAVOS ? null : $centavos;
    }
}
