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
     * Divide um valor em partes de centavos inteiros (Arquitetura, Cartões): 100,00 em 3 vira
     * 33,34 + 33,33 + 33,33. A sobra vai para as primeiras partes, e a soma é sempre o total.
     *
     * @return array<int>
     * @throws \InvalidArgumentException Total negativo ou menos de uma parte.
     */
    public static function dividir(int $total, int $partes): array
    {
        if ($total < 0 || $partes < 1) {
            throw new InvalidArgumentException('Divida um valor positivo em uma parte ou mais.');
        }
        $base = intdiv($total, $partes);
        $sobra = $total % $partes;

        return array_map(fn(int $indice): int => $base + ($indice < $sobra ? 1 : 0), range(0, $partes - 1));
    }

    /**
     * Reparte um valor (positivo ou negativo) na proporção dos pesos, em centavos inteiros
     * (HU-23: o rendimento de um banco entre as aplicações dele, pelo saldo de cada uma). A
     * sobra vai para quem ficou com o maior resto, e a soma é sempre o total. Guarda as chaves.
     *
     * @param array<array-key, int> $pesos Zero ou mais, com soma maior que zero.
     * @return array<array-key, int>
     * @throws \InvalidArgumentException Peso negativo ou soma zero.
     */
    public static function repartir(int $total, array $pesos): array
    {
        $soma = 0;
        foreach ($pesos as $peso) {
            if ($peso < 0) {
                throw new InvalidArgumentException('Reparta só com pesos de zero ou mais.');
            }
            $soma = self::somar($soma, $peso);
        }
        if ($soma === 0) {
            throw new InvalidArgumentException('Reparta com pelo menos um peso maior que zero.');
        }
        $sinal = $total < 0 ? -1 : 1;
        $valor = abs($total);
        $partes = [];
        $restos = [];
        foreach ($pesos as $chave => $peso) {
            [$partes[$chave], $restos[$chave]] = self::proporcao($valor, $peso, $soma);
        }
        $sobra = $valor - array_sum($partes);
        // Maior resto primeiro; no empate, a ordem dada.
        $ordem = array_keys($restos);
        $posicao = array_flip($ordem);
        usort($ordem, fn($a, $b): int => [$restos[$b], $posicao[$a]] <=> [$restos[$a], $posicao[$b]]);
        foreach (array_slice($ordem, 0, $sobra) as $chave) {
            $partes[$chave]++;
        }

        return array_map(fn(int $parte): int => $sinal * $parte, $partes);
    }

    /**
     * valor × peso ÷ soma, com o resto, sem passar pelo produto quando ele não cabe num inteiro:
     * multiplica bit a bit, dividindo a cada passo. O peso nunca passa da soma.
     *
     * @return array{int, int} O quociente e o resto.
     */
    private static function proporcao(int $valor, int $peso, int $soma): array
    {
        $produto = $valor * $peso;
        if (is_int($produto)) {
            return [intdiv($produto, $soma), $produto % $soma];
        }
        $quociente = 0;
        $resto = 0;
        foreach (str_split(decbin($peso)) as $bit) {
            $resto = 2 * $resto + ($bit === '1' ? $valor : 0);
            $quociente = 2 * $quociente + intdiv($resto, $soma);
            $resto %= $soma;
        }

        return [$quociente, $resto];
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
