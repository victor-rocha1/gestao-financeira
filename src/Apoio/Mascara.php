<?php
declare(strict_types=1);

namespace App\Apoio;

/**
 * Valores ocultos (HU-37; Figma: Co-dashboard-valores-ocultos). A máscara é posta no servidor:
 * o valor escondido não vai na página.
 */
final class Mascara
{
    public const PONTOS = '••••';

    /**
     * O valor em reais ou, com os valores ocultos, "R$ ••••".
     */
    public static function moeda(int $centavos, bool $ocultos): string
    {
        return $ocultos ? 'R$ ' . self::PONTOS : Formatador::formatarMoeda($centavos);
    }
}
