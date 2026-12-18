<?php
declare(strict_types=1);

namespace Financeiro\Model\Exception;

use RuntimeException;

/**
 * Consulta ou gravação de dado com perfil sem um perfil aberto.
 */
class PerfilNaoDefinidoException extends RuntimeException
{
}
