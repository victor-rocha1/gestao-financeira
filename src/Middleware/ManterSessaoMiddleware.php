<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Http\Cookie\Cookie;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Fechar o navegador não encerra a sessão (decisão do Victor na HU-02). O PHP só manda o
 * cookie da sessão quando ela começa; aqui ele volta a cada resposta, valendo 24 horas a
 * partir do último uso, como o Session.timeout.
 */
class ManterSessaoMiddleware implements MiddlewareInterface
{
    /**
     * Validade do cookie da sessão, em segundos: 24 horas.
     */
    public const VALIDADE = 86400;

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $resposta = $handler->handle($request);
        if (!$request instanceof ServerRequest || !$resposta instanceof Response) {
            return $resposta;
        }
        $sessao = $request->getSession();
        $id = $sessao->started() ? $sessao->id() : '';
        if ($id === '') {
            return $resposta;
        }

        return $resposta->withCookie(Cookie::create((string)session_name(), $id, [
            'expires' => DateTime::now()->addSeconds(self::VALIDADE),
            'path' => '/',
            'httponly' => true,
            'secure' => $request->is('https'),
            'samesite' => 'Lax',
        ]));
    }
}
