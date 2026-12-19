<?php
declare(strict_types=1);

namespace Financeiro\Action\Exception;

/**
 * O mesmo formulário enviado de novo (a mesma chave_envio no perfil): já foi gravado.
 */
class EnvioRepetidoException extends LancamentoRecusadoException
{
}
