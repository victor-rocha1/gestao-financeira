<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Core\Configure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Cabeçalhos de toda resposta (HT-05), inclusive arquivos e páginas de erro:
 *
 * - noindex: o sistema não aparece em buscador nenhum;
 * - HSTS no servidor, por https: o navegador passa a só usar https, também nas páginas de erro;
 * - política de conteúdo restrita: só script, estilo, imagem e fonte do próprio sistema, sem
 *   nada inline (o Alpine é a versão compatível, @alpinejs/csp). Formulário só para o sistema
 *   e para o Google, aonde o botão "Entrar com o Google" leva.
 *
 * O CspMiddleware do CakePHP pede um pacote a mais (paragonie/csp-builder); a política é fixa,
 * então basta o cabeçalho. Uma tela pode trazer a sua própria (a conferência, só com debug).
 * Com debug, a página de erro do CakePHP usa script e estilo inline e fica sem a política.
 */
class CabecalhosDeSegurancaMiddleware implements MiddlewareInterface
{
    /**
     * HSTS de um dia, sem subdomínios: não tem volta enquanto durar. Subir para um ano
     * (31536000) depois de conferir o https do domínio e do www na Hostinger (HT-06).
     */
    public const HSTS = 'max-age=86400';

    /**
     * A política de conteúdo. No servidor, também troca qualquer http por https.
     */
    public static function politica(bool $producao): string
    {
        $diretivas = [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'none'",
            "frame-ancestors 'none'",
            "form-action 'self' https://accounts.google.com",
        ];
        if ($producao) {
            $diretivas[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $diretivas);
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $resposta = $handler->handle($request)->withHeader('X-Robots-Tag', 'noindex, nofollow');
        $debug = (bool)Configure::read('debug');
        if (!$debug && $request->getUri()->getScheme() === 'https') {
            $resposta = $resposta->withHeader('Strict-Transport-Security', self::HSTS);
        }
        if ($resposta->hasHeader('Content-Security-Policy') || ($debug && $resposta->getStatusCode() >= 400)) {
            return $resposta;
        }

        return $resposta->withHeader('Content-Security-Policy', self::politica(!$debug));
    }
}
