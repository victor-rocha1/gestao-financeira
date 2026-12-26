<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Core\Configure;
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
 * cookie da sessão quando ela começa; aqui ele volta a cada resposta, valendo o
 * Session.timeout (config/app.php) a partir do último uso.
 */
class ManterSessaoMiddleware implements MiddlewareInterface
{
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
            'expires' => DateTime::now()->addMinutes((int)Configure::read('Session.timeout')),
            'path' => '/',
            'httponly' => true,
            'secure' => $request->is('https'),
            'samesite' => 'Lax',
        ]));
    }
}
