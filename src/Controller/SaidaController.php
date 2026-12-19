<?php
declare(strict_types=1);

namespace App\Controller;

use App\Middleware\VersaoDaSessaoMiddleware;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Response;

/**
 * Sair do sistema (HU-05), em Configurações > Segurança. Par do EntradaController.
 */
class SaidaController extends AppController
{
    /**
     * Sair não exige sessão: com a sessão já vencida (aba aberta há muito tempo) ou num clique
     * duplo, quem pediu para sair volta para a entrada sem o aviso "Sua sessão terminou".
     * Sair de todos continua exigindo, porque precisa saber de quem são as sessões.
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authentication->addUnauthenticatedActions(['sair']);
    }

    /**
     * "Sair": encerra só a sessão deste aparelho. Quem saiu por vontade própria volta para a
     * entrada sem o aviso "Sua sessão terminou".
     */
    public function sair(): Response
    {
        return $this->encerrarEsteAparelho();
    }

    /**
     * "Sair de todos os aparelhos": troca a versão da sessão, o que derruba as sessões dos
     * outros aparelhos no próximo clique (HU-02), e encerra a deste. A entrada mostra
     * "Sessão encerrada", como pede o Design.
     */
    public function sairDeTodos(): Response
    {
        /** @var \App\Model\Table\UsuariosTable $usuarios */
        $usuarios = $this->fetchTable('Usuarios');
        $usuarios->encerrarSessoes((int)$this->Authentication->getIdentityData('id'));

        $resposta = $this->encerrarEsteAparelho();
        $this->request->getSession()->write('Entrada.aviso', 'sessao_encerrada');

        return $resposta;
    }

    /**
     * Tira a identidade da sessão e apaga o cookie que diz que alguém entrou neste aparelho.
     */
    private function encerrarEsteAparelho(): Response
    {
        $this->Authentication->logout();
        $this->response = $this->response->withExpiredCookie(new Cookie(VersaoDaSessaoMiddleware::COOKIE));

        return $this->redirect('/entrar');
    }
}
