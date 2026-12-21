<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Faixas do orçamento (HU-28), pela porcentagem arredondada do limite já usado: até 70%
 * tranquilo, de 70% a 90% atenção, acima de 90% crítico. O valor é a cor no medidor.
 */
enum FaixaDoOrcamento: string
{
    case Tranquilo = 'tranquilo';
    case Atencao = 'atencao';
    case Critico = 'critico';

    public static function daPorcentagem(int $porcentagem): self
    {
        return match (true) {
            $porcentagem <= 70 => self::Tranquilo,
            $porcentagem <= 90 => self::Atencao,
            default => self::Critico,
        };
    }

    public function rotulo(): string
    {
        return match ($this) {
            self::Tranquilo => 'Tranquilo',
            self::Atencao => 'Atenção',
            self::Critico => 'Crítico',
        };
    }
}
