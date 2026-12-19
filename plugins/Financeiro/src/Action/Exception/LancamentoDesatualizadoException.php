<?php
declare(strict_types=1);

namespace Financeiro\Action\Exception;

/**
 * Edição ou exclusão feita sobre uma versão antiga: outro aparelho salvou antes.
 */
class LancamentoDesatualizadoException extends LancamentoRecusadoException
{
}
