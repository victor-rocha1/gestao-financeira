<?php
declare(strict_types=1);

namespace Financeiro\Model;

use Financeiro\Model\Exception\PerfilNaoDefinidoException;

/**
 * O perfil aberto na requisição, definido pelo PerfilDoEnderecoMiddleware e lido pelo
 * Behavior PorPerfil em toda consulta. Sem perfil definido, ler falha em vez de trazer tudo.
 */
final class PerfilAberto
{
    private static ?int $id = null;

    /**
     * Abre o perfil para as consultas desta requisição.
     */
    public static function definir(int $id): void
    {
        self::$id = $id;
    }

    /**
     * @throws \Financeiro\Model\Exception\PerfilNaoDefinidoException
     */
    public static function id(): int
    {
        if (self::$id === null) {
            throw new PerfilNaoDefinidoException('Nenhum perfil aberto: a consulta precisa do perfil do endereço.');
        }

        return self::$id;
    }

    /**
     * Se há perfil aberto.
     */
    public static function definido(): bool
    {
        return self::$id !== null;
    }

    /**
     * Fecha o perfil, no fim da requisição.
     */
    public static function limpar(): void
    {
        self::$id = null;
    }
}
