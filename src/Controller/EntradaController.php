<?php
declare(strict_types=1);

namespace App\Controller;

use App\Middleware\VersaoDaSessaoMiddleware;
use Cake\Core\Configure;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Cookie\CookieInterface;
use Cake\Http\Response;
use Cake\Log\Log;
use DateTimeImmutable;
use Financeiro\Middleware\PerfilDoEnderecoMiddleware;
use League\OAuth2\Client\Provider\Google;
use League\OAuth2\Client\Provider\GoogleUser;
use League\OAuth2\Client\Token\AccessToken;
use Throwable;

/**
 * Entrada do sistema: a tela com o botão do Google (HU-01) e, depois do login,
 * o último perfil usado naquele aparelho (Arquitetura, perfis).
 */
class EntradaController extends AppController
{
    /**
     * Códigos aceitos no cookie. Qualquer outro valor abre o Pessoal.
     */
    private const PERFIS = ['pessoal', 'vr'];

    /**
     * Motivos que a tela de entrada sabe explicar (HU-02).
     */
    private const AVISOS = ['conta_recusada', 'sessao_encerrada'];

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authentication->addUnauthenticatedActions(['entrar', 'google', 'retorno']);
    }

    /**
     * Redireciona para o último perfil, ou para o Pessoal na primeira vez.
     */
    public function index(): Response
    {
        $codigo = $this->request->getCookie(PerfilDoEnderecoMiddleware::COOKIE);
        if (!in_array($codigo, self::PERFIS, true)) {
            $codigo = 'pessoal';
        }

        return $this->redirect('/' . $codigo);
    }

    /**
     * Tela de entrada. Quem já entrou vai direto para o Início.
     */
    public function entrar(): ?Response
    {
        if ($this->Authentication->getIdentity() !== null) {
            return $this->redirect('/');
        }
        $aviso = $this->request->getSession()->consume('Entrada.aviso');
        // Sem sessão, mas este aparelho já tinha entrado: a sessão venceu (HU-02).
        if ($aviso === null && $this->request->getCookie(VersaoDaSessaoMiddleware::COOKIE) !== null) {
            $aviso = 'sessao_encerrada';
        }
        if ($this->request->getCookie(VersaoDaSessaoMiddleware::COOKIE) !== null) {
            $this->response = $this->response->withExpiredCookie(new Cookie(VersaoDaSessaoMiddleware::COOKIE));
        }
        $this->set([
            'voltar' => self::linkInterno($this->request->getQuery('redirect')),
            'aviso' => in_array($aviso, self::AVISOS, true) ? $aviso : null,
        ]);

        return null;
    }

    /**
     * Botão "Entrar com o Google": guarda o state e o link de volta e vai para o Google.
     */
    public function google(Google $google): Response
    {
        if ((string)Configure::read('Google.clientId') === '') {
            return $this->naoFoiPossivelEntrar();
        }
        $url = $google->getAuthorizationUrl(['scope' => ['openid', 'email', 'profile']]);
        $this->request->getSession()->write('Entrada', [
            'state' => $google->getState(),
            'voltar' => self::linkInterno($this->request->getData('redirect')),
        ]);

        return $this->redirect($url);
    }

    /**
     * Volta do Google. O state vale uma vez só; a conta precisa ser a autorizada.
     */
    public function retorno(Google $google): Response
    {
        $salvo = $this->request->getSession()->consume('Entrada');
        $state = $this->request->getQuery('state');
        $code = $this->request->getQuery('code');
        if (
            !is_array($salvo)
            || !is_string($salvo['state'] ?? null)
            || $salvo['state'] === ''
            || !is_string($state)
            || !is_string($code)
            || $this->request->getQuery('error') !== null
            || !hash_equals($salvo['state'], $state)
        ) {
            return $this->naoFoiPossivelEntrar();
        }

        try {
            $token = $google->getAccessToken('authorization_code', ['code' => $code]);
            $dono = $token instanceof AccessToken ? $google->getResourceOwner($token) : null;
        } catch (Throwable $erro) {
            // Só o tipo e a mensagem do erro: nunca o code nem o token.
            $motivo = $erro::class . ': ' . mb_substr($erro->getMessage(), 0, 300);
            Log::warning('Entrada com o Google falhou: ' . $motivo);

            return $this->naoFoiPossivelEntrar();
        }
        if (!$dono instanceof GoogleUser) {
            return $this->naoFoiPossivelEntrar();
        }

        /** @var \App\Model\Table\UsuariosTable $usuarios */
        $usuarios = $this->fetchTable('Usuarios');
        $usuario = $usuarios->autorizado(
            (string)$dono->getId(),
            (string)$dono->getEmail(),
            $dono->getEmailVerified() === true,
        );
        if ($usuario === null) {
            // A tela não diz qual é a conta certa nem repete a que tentou (HU-02).
            $this->request->getSession()->write('Entrada.aviso', 'conta_recusada');

            return $this->redirect('/entrar');
        }

        $this->Authentication->setIdentity(['id' => $usuario->id, 'versao_sessao' => $usuario->versao_sessao]);
        $this->response = $this->response->withCookie(Cookie::create(VersaoDaSessaoMiddleware::COOKIE, '1', [
            'expires' => new DateTimeImmutable('+1 year'),
            'httponly' => true,
            'secure' => !Configure::read('debug'),
            'samesite' => CookieInterface::SAMESITE_LAX,
        ]));

        return $this->redirect(self::linkInterno($salvo['voltar'] ?? '/'));
    }

    /**
     * Tela de entrada com "Não foi possível entrar." e o botão "Tente de novo".
     */
    private function naoFoiPossivelEntrar(): Response
    {
        $this->set(['voltar' => '/', 'erro' => true]);

        return $this->render('entrar');
    }

    /**
     * Só aceita caminho do próprio sistema ("/vr/..."). Endereço de fora, "//outro", "/\outro" ou
     * qualquer caractere de controle, espaço ou barra invertida (o navegador apaga TAB e quebra de
     * linha do endereço, e "/<TAB>/outro" viraria "//outro") vira "/".
     */
    private static function linkInterno(mixed $link): string
    {
        if (!is_string($link) || !preg_match('#^/(?!/)[^\x00-\x20\x7F\\\\]*$#D', $link)) {
            return '/';
        }

        return $link;
    }
}
