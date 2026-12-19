<?php
declare(strict_types=1);

namespace App\Apoio;

use App\Model\Entity\Usuario;
use Cake\Utility\Security;
use DateTimeInterface;

/**
 * Link de entrada de emergência (HU-06), para quando o Google não deixar entrar. Nasce só do
 * comando bin/cake usuario link_entrada, rodado por SSH no servidor.
 *
 * O link leva o usuário e o vencimento, assinados com o SECURITY_SALT. A assinatura cobre
 * também a versão da sessão: entrar pelo link sobe a versão (UsuariosTable::entrarPorLink),
 * e o mesmo link deixa de valer. Não precisa de coluna nova no banco.
 */
final class LinkDeEntrada
{
    /**
     * Validade do link: 10 minutos.
     */
    public const VALIDADE_SEGUNDOS = 600;

    /**
     * Caminho do link, com o vencimento contado a partir de agora.
     */
    public static function endereco(Usuario $usuario, DateTimeInterface $agora): string
    {
        $expira = $agora->getTimestamp() + self::VALIDADE_SEGUNDOS;

        return '/entrar/link?' . http_build_query([
            'usuario' => $usuario->id,
            'expira' => $expira,
            'assinatura' => self::assinatura($usuario, $expira),
        ]);
    }

    /**
     * Vale se a assinatura bate com o usuário, o vencimento e a versão da sessão de hoje, e se
     * ainda não venceu. Vencimento além de 10 minutos nunca vale: nem com o SECURITY_SALT
     * vazado dá para forjar um link que dure para sempre.
     */
    public static function confere(Usuario $usuario, int $expira, string $assinatura, DateTimeInterface $agora): bool
    {
        $segundos = $expira - $agora->getTimestamp();

        return $segundos > 0
            && $segundos <= self::VALIDADE_SEGUNDOS
            && hash_equals(self::assinatura($usuario, $expira), $assinatura);
    }

    /**
     * HMAC com uma chave só deste uso, tirada do SECURITY_SALT.
     */
    private static function assinatura(Usuario $usuario, int $expira): string
    {
        $chave = hash_hmac('sha256', 'link-de-entrada', Security::getSalt());

        return hash_hmac('sha256', $usuario->id . '|' . $expira . '|' . $usuario->versao_sessao, $chave);
    }
}
