<?php
declare(strict_types=1);

namespace Financeiro\Controller;

/**
 * Corrigir um valor de onde ele aparece e voltar para lá: o link leva `?volta=/pessoal/...`, o
 * formulário repete em `volta`, e quem salva (ou cancela) volta para essa tela.
 */
trait VoltaParaATela
{
    /**
     * O endereço do perfil, como `/pessoal` ou `/vr` (no AppController de cada perfil).
     */
    abstract protected function enderecoDoPerfil(): string;

    /**
     * Só vale uma tela do próprio perfil: qualquer outro endereço volta para a tela padrão.
     */
    protected function telaDeVolta(string $padrao): string
    {
        $volta = $this->request->getData('volta') ?? $this->request->getQuery('volta');
        $perfil = preg_quote($this->enderecoDoPerfil(), '~');

        return is_string($volta) && preg_match('~^' . $perfil . '(/[a-z0-9-]+)*$~D', $volta) === 1 ? $volta : $padrao;
    }
}
