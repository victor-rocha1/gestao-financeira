<?php
declare(strict_types=1);

namespace Financeiro\Action\Exception;

use RuntimeException;

/**
 * Operação recusada num investimento (HU-21): arquivar com saldo ou desfazer a exclusão com o
 * nome já usado. A mensagem é para a tela.
 */
class InvestimentoRecusadoException extends RuntimeException
{
}
