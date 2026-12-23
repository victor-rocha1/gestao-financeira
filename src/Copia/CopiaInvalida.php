<?php
declare(strict_types=1);

namespace App\Copia;

use RuntimeException;

/**
 * A cópia não pôde ser feita, aberta ou aplicada. A mensagem pode ir para a tela.
 */
class CopiaInvalida extends RuntimeException
{
}
