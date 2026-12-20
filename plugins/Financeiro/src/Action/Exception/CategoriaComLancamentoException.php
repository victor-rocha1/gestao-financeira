<?php
declare(strict_types=1);

namespace Financeiro\Action\Exception;

use RuntimeException;

/**
 * Categoria com lançamento ou com subcategoria não é apagada, só arquivada. A mensagem é para a tela.
 */
class CategoriaComLancamentoException extends RuntimeException
{
}
