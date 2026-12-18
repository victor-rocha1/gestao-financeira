<?php
declare(strict_types=1);

namespace App\Middleware;

use Authentication\AuthenticationServiceInterface;
use Authentication\IdentityInterface;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Confere a versao_sessao a cada pedido (HU-02). Sessão com versão antiga ("Sair de todos os
 * aparelhos", HU-05), sem versão ou de usuário que não existe mais é encerrada e vai para a
 * entrada com o aviso "Sua sessão terminou".
 */
class VersaoDaSessaoMiddleware implements MiddlewareInterface
{
    use LocatorAwareTrait;

    /**
     * Cookie gravado ao entrar. Só diz que alguém entrou neste aparelho, sem nenhum dado.
     */
    public const COOKIE = 'sessao_aberta';

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $identidade = $request->getAttribute('identity');
        if (!$identidade instanceof IdentityInterface || $this->versaoEmDia($identidade)) {
            return $handler->handle($request);
        }

        /** @var \Authentication\AuthenticationServiceInterface $servico */
        $servico = $request->getAttribute('authentication');
        assert($servico instanceof AuthenticationServiceInterface);
        $resultado = $servico->clearIdentity($request, new Response());
        $pedido = $resultado['request'];
        assert($pedido instanceof ServerRequest);
        $pedido->getSession()->write('Entrada.aviso', 'sessao_encerrada');

        /** @var \Cake\Http\Response $resposta */
        $resposta = $resultado['response'];

        return $resposta
            ->withExpiredCookie(new Cookie(self::COOKIE))
            ->withLocation(Router::url('/entrar'))
            ->withStatus(302);
    }

    /**
     * A versão guardada na sessão é a mesma do banco.
     */
    private function versaoEmDia(IdentityInterface $identidade): bool
    {
        $dados = $identidade->getOriginalData();
        $id = $dados['id'] ?? null;
        $versao = $dados['versao_sessao'] ?? null;
        if (!is_numeric($id) || !is_numeric($versao)) {
            return false;
        }
        $atual = $this->fetchTable('Usuarios')->find()
            ->select(['versao_sessao'])
            ->where(['id' => (int)$id])
            ->disableHydration()
            ->first();

        return is_array($atual) && (int)$atual['versao_sessao'] === (int)$versao;
    }
}
