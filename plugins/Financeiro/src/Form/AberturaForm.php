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

    public const FALTA_DIZER_A_CONTA = 'Diga se este dinheiro já estava no saldo de uma conta.';

    /**
     * A resposta de quem não tinha o investimento no saldo do passo 1.
     */
    public const FORA = 'fora';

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
     * Passo 5: `investimentos[investimento][saldo|aplicado|conta]`. Aplicado vazio é "não sei"
     * (null). `conta` só vem quando a tela pergunta, e com saldo a resposta é obrigatória.
     *
     * @return array{valores: array<int, array{saldo: int, aplicado: int|null, conta?: int|null}>, erros: array<string, string>}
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
            ];
            if (array_key_exists('conta', $campos)) {
                if ((int)$saldo > 0 && self::semResposta($campos['conta'])) {
                    $erros["investimentos[$investimento][conta]"] = self::FALTA_DIZER_A_CONTA;
                }
                $valores[(int)$investimento]['conta'] = self::conta($campos['conta']);
            }
        }

        return ['valores' => $erros === [] ? $valores : [], 'erros' => $erros];
    }

    /**
     * O valor do item novo, no bloco de adicionar: o saldo (passos 1 e 5) ou o dinheiro da pessoa (2).
     *
     * @param array<string, mixed> $dados
     * @return array{valor: int, erros: array<string, string>}
     */
    public static function novo(array $dados): array
    {
        $soma = 0;
        $erros = [];
        foreach (['novo_saldo', 'novo_valor'] as $campo) {
            $valor = self::valor($dados[$campo] ?? '');
            if ($valor === null) {
                $erros[$campo] = self::ERRO;
            }
            $soma += (int)$valor;
        }

        if ($soma > 0 && array_key_exists('novo_conta', $dados) && self::semResposta($dados['novo_conta'])) {
            $erros['novo_conta'] = self::FALTA_DIZER_A_CONTA;
        }

        return ['valor' => $soma, 'erros' => $erros];
    }

    /**
     * A conta em cujo saldo o investimento já estava. Nulo: estava fora.
     */
    public static function conta(mixed $resposta): ?int
    {
        return is_numeric($resposta) ? (int)$resposta : null;
    }

    private static function semResposta(mixed $resposta): bool
    {
        return $resposta !== self::FORA && !is_numeric($resposta);
    }

    /**
     * Se o bloco de adicionar foi preenchido, mesmo que a pessoa siga sem apertar "Adicionar".
     *
     * @param array<string, mixed> $dados
     */
    public static function temNovo(array $dados): bool
    {
        foreach (['corrigindo', 'nome', 'novo_saldo', 'novo_valor', 'limite', 'valor'] as $campo) {
            if (is_string($dados[$campo] ?? null) && trim($dados[$campo]) !== '') {
                return true;
            }
        }

        return false;
    }

    private static function valor(mixed $texto): ?int
    {
        if (!is_string($texto)) {
            return null;
        }

        return trim($texto) === '' ? 0 : Dinheiro::deTexto($texto);
    }
}
