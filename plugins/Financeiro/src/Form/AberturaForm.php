<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;

/**
 * Os valores da Abertura (HU-14), um campo por conta (e por pessoa e conta): texto no formato
 * brasileiro, vazio é zero. Devolve os centavos e os erros pelo nome do campo; quem confere
 * contas e somas é a GravarAbertura.
 */
final class AberturaForm
{
    public const ERRO = 'Informe um valor como 1.234,56.';

    /**
     * @return array{valores: array<int, int>, erros: array<string, string>}
     */
    public static function saldos(mixed $textos): array
    {
        $valores = [];
        $erros = [];
        foreach (is_array($textos) ? $textos : [] as $conta => $texto) {
            $valor = self::valor($texto);
            if ($valor === null) {
                $erros["saldos[$conta]"] = self::ERRO;
            } else {
                $valores[(int)$conta] = $valor;
            }
        }

        return ['valores' => $valores, 'erros' => $erros];
    }

    /**
     * @return array{valores: array<int, array<int, int>>, erros: array<string, string>}
     */
    public static function terceiros(mixed $textos): array
    {
        $valores = [];
        $erros = [];
        foreach (is_array($textos) ? $textos : [] as $pessoa => $porConta) {
            foreach (is_array($porConta) ? $porConta : [] as $conta => $texto) {
                $valor = self::valor($texto);
                if ($valor === null) {
                    $erros["terceiros[$pessoa][$conta]"] = self::ERRO;
                } else {
                    $valores[(int)$pessoa][(int)$conta] = $valor;
                }
            }
        }

        return ['valores' => $valores, 'erros' => $erros];
    }

    private static function valor(mixed $texto): ?int
    {
        if (!is_string($texto)) {
            return null;
        }

        return trim($texto) === '' ? 0 : Dinheiro::deTexto($texto);
    }
}
