<?php
declare(strict_types=1);

namespace Financeiro\Action\Exception;

use RuntimeException;

/**
 * Lançamento que a Action GravarLancamento não grava. A mensagem é para a tela.
 */
class LancamentoRecusadoException extends RuntimeException
{
}
