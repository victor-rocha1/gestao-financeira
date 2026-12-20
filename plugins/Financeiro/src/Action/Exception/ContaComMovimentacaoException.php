<?php
declare(strict_types=1);

namespace Financeiro\Action\Exception;

use RuntimeException;

/**
 * Conta com movimentação não é apagada, só arquivada. A mensagem é para a tela.
 */
class ContaComMovimentacaoException extends RuntimeException
{
}
