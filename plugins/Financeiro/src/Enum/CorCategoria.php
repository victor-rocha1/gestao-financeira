<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Cores das categorias (Design, seção Categorias; coluna categorias.cor). Cada uma tem o
 * ícone e o fundo suave em --cor-categoria-{cor} e --cor-categoria-{cor}-suave.
 */
enum CorCategoria: string
{
    case Azul = 'azul';
    case Verde = 'verde';
    case Roxo = 'roxo';
    case Rosa = 'rosa';
    case Laranja = 'laranja';
    case Petroleo = 'petroleo';
    case Cinza = 'cinza';
}
