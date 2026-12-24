<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Controller\AppController as BaseController;
use Cake\Event\EventInterface;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Controller\CobraNoCartao;

/**
 * Base dos controllers do plugin Victor.
 */
class AppController extends BaseController
{
    use CobraNoCartao;

    /**
     * Toda tela do perfil abre com o menu (layout `perfil`, HU-04).
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()->setLayout('perfil');
    }

    /**
     * O que o cartão cobra sozinho entra na fatura ao abrir qualquer tela.
     */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->cobrarNoCartao();
    }

    /**
     * O endereço do perfil, para as telas comuns do Financeiro.
     */
    protected function enderecoDoPerfil(): string
    {
        return '/pessoal';
    }

    /**
     * A retirada e o aporte se mudam pela tela da empresa, que muda os dois perfis.
     */
    protected function movimentarSocio(GravarLancamento $gravar): ?MovimentarSocio
    {
        return null;
    }

    /**
     * O saldo de 31/12/2026 se corrige na Abertura (reabrindo, se já começou).
     */
    protected function telaDaAbertura(): string
    {
        return '/pessoal/abertura';
    }
}
