<?php
declare(strict_types=1);

namespace VR\Controller;

use Cake\Core\Configure;
use Cake\Http\Response;
use Financeiro\Action\CadastrarCartao;
use Financeiro\Service\OpcoesDoCartao;

/**
 * Faturas da empresa (HU-33 F8; Figma: Co-vr-faturas e Ce-vr-faturas). A empresa ainda não tem
 * cartão (decisão 5 da lista definitiva): a tela mostra o estado vazio e o cadastro de cartão
 * é o mesmo do Pessoal, para quando o cartão existir.
 */
class FaturasController extends AppController
{
    private const LISTA = '/vr/faturas';

    /**
     * Os cartões ativos da empresa, ou o estado vazio.
     */
    public function index(): void
    {
        $this->set([
            'titulo' => 'Faturas',
            'subtitulo' => 'Cartão da empresa',
            'secao' => 'faturas',
            'empresa' => (string)Configure::read('identidade.empresa.nome'),
            'cartoes' => $this->fetchTable('Financeiro.Cartoes')->find()
                ->contain(['Contas'])
                ->where(['Contas.arquivada_em IS' => null])
                ->orderBy(['Cartoes.id' => 'ASC'])
                ->all()
                ->toList(),
        ]);
    }

    /**
     * Cadastro de cartão (Financeiro.formulario_cartao).
     */
    public function novo(): ?Response
    {
        /** @var \Financeiro\Model\Entity\Cartao $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->newEmptyEntity();
        if ($this->request->is('post')) {
            $cartao = (new CadastrarCartao())->criar((array)$this->request->getData());
            if (!$cartao->hasErrors()) {
                $this->Flash->sucesso('Cartão cadastrado.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->set([
            'titulo' => 'Novo cartão',
            'secao' => 'faturas',
            'voltar' => self::LISTA,
            'cartao' => $cartao,
        ] + (new OpcoesDoCartao())->ler());

        return null;
    }
}
