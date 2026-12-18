<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;
use Financeiro\Middleware\PerfilDoEnderecoMiddleware;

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
        $this->set('voltar', self::linkInterno($this->request->getQuery('redirect')));

        return null;
    }

    /**
     * Só aceita caminho do próprio sistema ("/vr/..."). Endereço de fora, "//outro" ou "/\outro" vira "/".
     */
    private static function linkInterno(mixed $link): string
    {
        if (!is_string($link) || !str_starts_with($link, '/') || preg_match('#^/[/\\\\]#', $link)) {
            return '/';
        }

        return $link;
    }
}
