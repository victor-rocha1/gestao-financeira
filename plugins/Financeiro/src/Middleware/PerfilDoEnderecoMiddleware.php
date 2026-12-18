<?php
declare(strict_types=1);

namespace Financeiro\Middleware;

use Authentication\Authenticator\UnauthenticatedException;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Model\PerfilAberto;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Abre o perfil do endereço (/pessoal/..., /vr/...) para a tela, se o usuário o tiver.
 *
 * As rotas de cada perfil levam o parâmetro `perfil` com o código. Rota sem ele passa
 * direto. Sem usuário, vai para a entrada; perfil que o usuário não tem, 404, sem dizer se existe.
 * O perfil fica aberto só enquanto a tela roda, e o código vai para o cookie
 * `ultimo_perfil`, que a entrada usa para abrir o último perfil daquele aparelho.
 *
 * Entra pelo FinanceiroPlugin no fim da fila: roda depois do roteamento e do login.
 */
class PerfilDoEnderecoMiddleware implements MiddlewareInterface
{
    use LocatorAwareTrait;

    public const COOKIE = 'ultimo_perfil';

    /**
     * Confere o perfil, abre-o durante a tela e lembra o código no aparelho.
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $codigo = $request instanceof ServerRequest ? $request->getParam('perfil') : null;
        if (!is_string($codigo) || $codigo === '') {
            return $handler->handle($request);
        }

        $usuario = $this->usuario($request);
        if ($usuario === null) {
            // O AuthenticationMiddleware transforma em ida para /entrar, guardando o link pedido.
            throw new UnauthenticatedException();
        }

        $perfil = $this->fetchTable('Financeiro.Perfis')
            ->find('doUsuario', usuario: $usuario, codigo: $codigo)
            ->first();
        if ($perfil === null) {
            throw new NotFoundException();
        }

        PerfilAberto::definir((int)$perfil->get('id'));
        try {
            $resposta = $handler->handle($request->withAttribute('perfil', $perfil));
        } finally {
            PerfilAberto::limpar();
        }

        return $resposta instanceof Response ? $resposta->withCookie($this->lembrar($codigo, $request)) : $resposta;
    }

    /**
     * O id do usuário que entrou (o `identity` que o login da HU-01 põe na requisição).
     */
    private function usuario(ServerRequestInterface $request): ?int
    {
        $identidade = $request->getAttribute('identity');
        if (!is_object($identidade) || !method_exists($identidade, 'getIdentifier')) {
            return null;
        }
        $id = $identidade->getIdentifier();

        return is_numeric($id) ? (int)$id : null;
    }

    /**
     * Cookie do último perfil, válido por um ano naquele aparelho.
     */
    private function lembrar(string $codigo, ServerRequestInterface $request): Cookie
    {
        return Cookie::create(self::COOKIE, $codigo, [
            'expires' => DateTime::now()->addYears(1),
            'path' => '/',
            'httponly' => true,
            'secure' => $request instanceof ServerRequest && $request->is('https'),
            'samesite' => 'Lax',
        ]);
    }
}
