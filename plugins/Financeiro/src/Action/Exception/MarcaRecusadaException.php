<?php
declare(strict_types=1);

namespace Financeiro\Action\Exception;

use RuntimeException;

/**
 * A marca à mão do checklist (HU-31) não vale: a assinatura não se marca, e o item que o
 * sistema já marcou pelo lançamento não se marca nem se desmarca à mão.
 */
class MarcaRecusadaException extends RuntimeException
{
}
