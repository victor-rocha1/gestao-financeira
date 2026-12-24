<?php
declare(strict_types=1);

namespace Financeiro\Service;

/**
 * Uma cor para cada parte da barra dividida, sem repetir: duas partes da mesma cor não se
 * distinguem. A primeira fica com a cor dela e a repetida pega uma livre.
 */
final class CoresDaBarra
{
    /**
     * Na ordem em que são usadas: as das categorias, as extras (--cor-serie-*) e, por último, as
     * duas que mais lembram outras.
     */
    public const LIVRES = ['verde', 'laranja', 'roxo', 'rosa', 'azul', 'amarelo', 'marrom', 'ceu', 'lima', 'lilas', 'vinho', 'petroleo', 'cinza'];

    /**
     * As cores com nome próprio que são iguais a uma das livres.
     */
    private const IGUAIS = [
        'principal' => 'azul',
        'inter' => 'laranja',
        'neutro' => 'cinza',
        'pendentes' => 'verde',
        'guardar' => 'petroleo',
        'reservas' => 'roxo',
        'mae' => 'petroleo',
    ];

    /**
     * @template T of array{cor: string}
     * @param list<T> $partes Na ordem de quem escolhe primeiro.
     * @return list<T>
     */
    public static function semRepetir(array $partes): array
    {
        $cores = array_map(fn(array $parte): string => self::IGUAIS[$parte['cor']] ?? $parte['cor'], $partes);
        $livres = array_values(array_diff(self::LIVRES, $cores));
        $usadas = [];
        foreach ($cores as $indice => $cor) {
            if (in_array($cor, $usadas, true)) {
                // Acabaram as livres: fica a dela.
                $partes[$indice]['cor'] = array_shift($livres) ?? $partes[$indice]['cor'];
            }
            $usadas[] = $cor;
        }

        return $partes;
    }
}
