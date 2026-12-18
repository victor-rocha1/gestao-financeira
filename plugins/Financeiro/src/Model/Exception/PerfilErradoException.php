<?php
declare(strict_types=1);

namespace Financeiro\Model\Exception;

use RuntimeException;

/**
 * Tentativa de gravar ou apagar registro de um perfil que não é o aberto.
 */
class PerfilErradoException extends RuntimeException
{
}
