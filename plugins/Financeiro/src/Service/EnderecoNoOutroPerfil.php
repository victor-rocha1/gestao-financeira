<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\Routing\Router;

/**
 * Para onde vai a troca de perfil (HU-03): a mesma seção do outro lado, se ela existir,
 * ou o Início dele. Números e filtros depois da seção ficam para trás: são dados do
 * perfil que está sendo deixado.
 *
 * Não conhece os perfis: recebe os códigos que aparecem no endereço (/codigo/...).
 */
class EnderecoNoOutroPerfil
{
    /**
     * @param string $caminho Caminho aberto agora, sem a base nem a query (ex.: /pessoal/relatorios).
     * @param string $de Código do perfil aberto.
     * @param string $para Código do perfil escolhido.
     * @return string Caminho no perfil escolhido.
     */
    public function para(string $caminho, string $de, string $para): string
    {
        $inicio = '/' . $para;
        $padrao = '#^/' . preg_quote($de, '#') . '/([a-z0-9]+(?:-[a-z0-9]+)*)(?:/[^\x00-\x20\x7F]*)?$#D';
        if (!preg_match($padrao, $caminho, $partes)) {
            return $inicio;
        }

        // A primeira rota que aceita o endereço, como no Router, sem montar um pedido
        // (o ServerRequest cria uma sessão e mexe no ini dela).
        $destino = $inicio . '/' . $partes[1];
        foreach (Router::getRouteCollection()->routes() as $rota) {
            $achada = $rota->parse($destino, 'GET');
            if ($achada !== null) {
                return ($achada['perfil'] ?? null) === $para ? $destino : $inicio;
            }
        }

        return $inicio;
    }
}
