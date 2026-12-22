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

    /**
     * Passo 3: `cartoes[cartão][fechada|aberta]`.
     *
     * @return array{valores: array<int, array{fechada: int, aberta: int}>, erros: array<string, string>}
     */
    public static function cartoes(mixed $textos): array
    {
        $valores = [];
        $erros = [];
        foreach (is_array($textos) ? $textos : [] as $cartao => $faturas) {
            $valores[(int)$cartao] = ['fechada' => 0, 'aberta' => 0];
            foreach (['fechada', 'aberta'] as $qual) {
                $valor = self::valor(is_array($faturas) ? ($faturas[$qual] ?? '') : null);
                if ($valor === null) {
                    $erros["cartoes[$cartao][$qual]"] = self::ERRO;
                } else {
                    $valores[(int)$cartao][$qual] = $valor;
                }
            }
        }

        return ['valores' => $valores, 'erros' => $erros];
    }

    /**
     * Passo 5: `investimentos[investimento][saldo|aplicado|livre]`. Aplicado vazio é "não sei" (null).
     * `livre` marcado: a aplicação conta como recurso no dinheiro livre.
     *
     * @return array{valores: array<int, array{saldo: int, aplicado: int|null, livre: bool}>, erros: array<string, string>}
     */
    public static function investimentos(mixed $textos): array
    {
        $valores = [];
        $erros = [];
        foreach (is_array($textos) ? $textos : [] as $investimento => $campos) {
            $campos = is_array($campos) ? $campos : [];
            $saldo = self::valor($campos['saldo'] ?? '');
            $texto = $campos['aplicado'] ?? '';
            $aplicado = is_string($texto) && trim($texto) === '' ? null : self::valor($texto);
            if ($saldo === null) {
                $erros["investimentos[$investimento][saldo]"] = self::ERRO;
            }
            if ($aplicado === null && !(is_string($texto) && trim($texto) === '')) {
                $erros["investimentos[$investimento][aplicado]"] = self::ERRO;
            }
            $valores[(int)$investimento] = [
                'saldo' => (int)$saldo,
                'aplicado' => $aplicado,
                'livre' => ($campos['livre'] ?? '0') === '1',
            ];
        }

        return ['valores' => $erros === [] ? $valores : [], 'erros' => $erros];
    }

    private static function valor(mixed $texto): ?int
    {
        if (!is_string($texto)) {
            return null;
        }

        return trim($texto) === '' ? 0 : Dinheiro::deTexto($texto);
    }
}
