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
 * entrada com o aviso "Sua sessão terminou". As preferências do usuário (HU-37) seguem no pedido,
 * no atributo `preferencias`.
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
        if (!$identidade instanceof IdentityInterface) {
            return $handler->handle($request);
        }
        $usuario = $this->usuario($identidade);
        if ($usuario !== null) {
            return $handler->handle($request->withAttribute('preferencias', [
                'tema' => (string)$usuario['tema'],
                'valores_ocultos' => (bool)$usuario['valores_ocultos'],
                'dias_aviso_vencimento' => $usuario['dias_aviso_vencimento'] === null ? null : (int)$usuario['dias_aviso_vencimento'],
            ]));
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
     * O usuário da sessão, quando a versão guardada nela é a mesma do banco. Vem com as
     * preferências (HU-37), que toda tela usa: assim é uma leitura só por pedido.
     *
     * @return array<string, mixed>|null
     */
    private function usuario(IdentityInterface $identidade): ?array
    {
        $dados = $identidade->getOriginalData();
        $id = $dados['id'] ?? null;
        $versao = $dados['versao_sessao'] ?? null;
        if (!is_numeric($id) || !is_numeric($versao)) {
            return null;
        }
        $atual = $this->fetchTable('Usuarios')->find()
            ->select(['versao_sessao', 'tema', 'valores_ocultos', 'dias_aviso_vencimento'])
            ->where(['id' => (int)$id])
            ->disableHydration()
            ->first();

        return is_array($atual) && (int)$atual['versao_sessao'] === (int)$versao ? $atual : null;
    }
}
