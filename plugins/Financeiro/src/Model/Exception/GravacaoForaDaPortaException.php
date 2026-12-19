<?php
declare(strict_types=1);

namespace Financeiro\Model\Exception;

use RuntimeException;

/**
 * Gravação recusada pela Table: lançamentos e linhas só pela Action GravarLancamento,
 * e o histórico só recebe inclusão.
 */
class GravacaoForaDaPortaException extends RuntimeException
{
}
