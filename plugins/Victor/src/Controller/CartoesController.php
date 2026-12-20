<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Response;
use Financeiro\Action\CadastrarCartao;
use Financeiro\Enum\Banco;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Service\ListaDeCartoes;

/**
 * Cartões de crédito do perfil Pessoal (HU-15): a lista, o cadastro, a edição e o arquivamento.
 * Recebe e responde; quem grava é a Action CadastrarCartao.
 */
class CartoesController extends AppController
{
    private const LISTA = '/pessoal/cartoes';

    /**
     * @return void
     */
    public function index(): void
    {
        $lista = new ListaDeCartoes();
        $this->set([
            'titulo' => 'Cartões',
            'secao' => 'cartoes',
            'cartoes' => $lista->ativos(),
            'arquivados' => $lista->arquivados(),
        ]);
    }

    /**
     * @return \Cake\Http\Response|null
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
        $this->formulario($cartao, 'Novo cartão');

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function editar(string $id): ?Response
    {
        $cadastrar = new CadastrarCartao();
        $cartao = $cadastrar->buscar((int)$id);
        $cartao->patch([
            'nome' => $cartao->conta?->nome,
            'banco' => $cartao->conta?->banco,
            'limite' => Formatador::formatarCampo($cartao->limite_centavos),
        ]);
        if ($this->request->is('post')) {
            $cartao = $cadastrar->editar((int)$id, (array)$this->request->getData());
            if (!$cartao->hasErrors()) {
                $this->Flash->sucesso('Cartão salvo.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->formulario($cartao, 'Editar cartão');

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function arquivar(string $id): Response
    {
        (new CadastrarCartao())->arquivar((int)$id);
        $this->Flash->sucesso('Cartão arquivado.');

        return $this->redirect(self::LISTA);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function reativar(string $id): Response
    {
        (new CadastrarCartao())->reativar((int)$id);
        $this->Flash->sucesso('Cartão reativado.');

        return $this->redirect(self::LISTA);
    }

    /**
     * Formulário de novo cartão e de edição: bancos para a arte, os 31 dias e as contas que
     * podem pagar a fatura (bancos e carteira ativos do perfil).
     */
    private function formulario(Cartao $cartao, string $titulo): void
    {
        $bancos = [];
        foreach (Banco::cases() as $banco) {
            $bancos[$banco->value] = $banco->rotulo();
        }
        $dias = array_combine(range(1, 31), array_map('strval', range(1, 31)));

        $this->set([
            'titulo' => $titulo,
            'secao' => 'cartoes',
            'cartao' => $cartao,
            'bancos' => $bancos,
            'dias' => $dias,
            'contasPagamento' => $this->fetchTable('Financeiro.Contas')->find('comSaldo')
                ->find('list', valueField: 'nome')
                ->orderBy(['Contas.id' => 'ASC'])
                ->toArray(),
        ]);
        $this->viewBuilder()->setTemplate('formulario');
    }
}
