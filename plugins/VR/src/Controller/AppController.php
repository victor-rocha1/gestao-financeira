<?php
declare(strict_types=1);

namespace VR\Controller;

use App\Controller\AppController as BaseController;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Controller\CobraNoCartao;
use Financeiro\Model\PerfilAberto;

/**
 * Base dos controllers do plugin VR.
 */
class AppController extends BaseController
{
    use CobraNoCartao;

    /**
     * Endereço do saldo inicial (HU-33 F1). Sem ele concluído, o perfil só mostra essa tela.
     */
    protected const SALDO_INICIAL = '/vr/saldo-inicial';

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
     * Na primeira vez, qualquer tela leva ao saldo inicial; ali o menu e o Lançar somem
     * (variável `semMenu`), e a bolinha de trocar de perfil continua.
     */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        if (!PerfilAberto::definido() || $this->comecado()) {
            $this->cobrarNoCartao();

            return;
        }
        $this->set('semMenu', true);
        if ($this->request->getParam('controller') !== 'SaldoInicial') {
            $event->setResult($this->redirect(self::SALDO_INICIAL));
        }
    }

    /**
     * O endereço do perfil, para as telas comuns do Financeiro.
     */
    protected function enderecoDoPerfil(): string
    {
        return '/vr';
    }

    /**
     * A retirada e o aporte do sócio: a empresa é o perfil aberto e o Pessoal, o do mesmo
     * usuário. Sem perfil Pessoal, null.
     */
    protected function movimentarSocio(GravarLancamento $gravar): ?MovimentarSocio
    {
        $empresa = PerfilAberto::id();
        $usuario = $this->fetchTable('Financeiro.Perfis')->get($empresa)->get('user_id');
        $pessoal = $this->fetchTable('Financeiro.Perfis')->find()
            ->where(['Perfis.user_id' => $usuario, 'Perfis.codigo' => 'pessoal'])
            ->first();
        if ($pessoal === null) {
            return null;
        }
        $nome = (string)Configure::read('identidade.empresa.nome');

        return new MovimentarSocio($gravar, $empresa, (int)$pessoal->get('id'), 'Retirada da ' . $nome, 'Colocado na ' . $nome);
    }

    /**
     * O saldo inicial do perfil aberto já foi informado.
     */
    protected function comecado(): bool
    {
        return $this->fetchTable('Financeiro.Perfis')->get(PerfilAberto::id())->get('abertura_concluida_em') !== null;
    }

    /**
     * O saldo de 31/12/2026 da empresa se corrige numa tela só dele.
     */
    protected function telaDaAbertura(): string
    {
        return '/vr/saldo-inicial/corrigir';
    }
}
