<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;
use Financeiro\Middleware\PerfilDoEnderecoMiddleware;

/**
 * Entrada do sistema: abre o último perfil usado naquele aparelho (Arquitetura, perfis).
 */
class EntradaController extends AppController
{
    /**
     * Códigos aceitos no cookie. Qualquer outro valor abre o Pessoal.
     */
    private const PERFIS = ['pessoal', 'vr'];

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
}
