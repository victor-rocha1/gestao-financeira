<?php
declare(strict_types=1);

namespace App\Controller;

use App\Middleware\VersaoDaSessaoMiddleware;
use App\Model\Entity\Usuario;
use Cake\Core\Configure;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\Log\Log;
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
        $this->Authentication->addUnauthenticatedActions(['entrar', 'google', 'retorno', 'link', 'usarLink']);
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

        return $this->entrarComo($usuario, self::linkInterno($salvo['voltar'] ?? '/'));
    }

    /**
     * Link de emergência (HU-06), gerado por bin/cake usuario link_entrada. Abrir só confere e
     * mostra a entrada com o botão "Entrar": a prévia de link de um app de mensagens não gasta
     * o link nem ganha a sessão. Usado, vencido ou alterado, volta para a entrada sem motivo.
     */
    public function link(): ?Response
    {
        $partes = self::partesDoLink($this->request->getQueryParams());
        /** @var \App\Model\Table\UsuariosTable $usuarios */
        $usuarios = $this->fetchTable('Usuarios');
        if ($partes === null || !$usuarios->linkValido(...$partes, agora: DateTime::now())) {
            return $this->redirect('/entrar');
        }
        $this->set([
            'voltar' => '/',
            'link' => [
                'url' => '/entrar/link',
                'campos' => ['usuario' => $partes[0], 'expira' => $partes[1], 'assinatura' => $partes[2]],
            ],
        ]);

        return $this->render('entrar');
    }

    /**
     * Botão "Entrar" da confirmação: com o link válido, abre a sessão. O link não vale de novo.
     */
    public function usarLink(): Response
    {
        $partes = self::partesDoLink((array)$this->request->getData());
        /** @var \App\Model\Table\UsuariosTable $usuarios */
        $usuarios = $this->fetchTable('Usuarios');
        $usuario = $partes === null ? null : $usuarios->entrarPorLink(...$partes, agora: DateTime::now());
        if ($usuario === null) {
            return $this->redirect('/entrar');
        }
        // Sem a assinatura: só o fato, para um uso indevido não passar em branco.
        Log::warning('Entrada pelo link de emergência (usuário ' . $usuario->id . ').');

        return $this->entrarComo($usuario, '/');
    }

    /**
     * Usuário, vencimento e assinatura do link, ou null se faltar algum ou vier estranho.
     *
     * @param array<mixed> $dados
     * @return array{0: int, 1: int, 2: string}|null
     */
    private static function partesDoLink(array $dados): ?array
    {
        $id = filter_var($dados['usuario'] ?? null, FILTER_VALIDATE_INT);
        $expira = filter_var($dados['expira'] ?? null, FILTER_VALIDATE_INT);
        $assinatura = $dados['assinatura'] ?? null;
        if ($id === false || $expira === false || !is_string($assinatura)) {
            return null;
        }

        return [$id, $expira, $assinatura];
    }

    /**
     * Abre a sessão e grava o cookie que diz que este aparelho entrou (HU-02).
     */
    private function entrarComo(Usuario $usuario, string $destino): Response
    {
        $this->Authentication->setIdentity(['id' => $usuario->id, 'versao_sessao' => $usuario->versao_sessao]);
        $this->response = $this->response->withCookie(Cookie::create(VersaoDaSessaoMiddleware::COOKIE, '1', [
            'expires' => DateTime::now()->addYears(1),
            'path' => '/',
            'httponly' => true,
            'secure' => $this->request->is('https'),
            'samesite' => 'Lax',
        ]));

        return $this->redirect($destino);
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
