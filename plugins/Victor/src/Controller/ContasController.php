<?php
declare(strict_types=1);

namespace Victor\Controller;

use Cake\Http\Response;
use Financeiro\Action\CadastrarConta;
use Financeiro\Action\Exception\ContaComMovimentacaoException;
use Financeiro\Enum\Banco;
use Financeiro\Enum\TipoConta;
use Financeiro\Model\Entity\Conta;
use Financeiro\Service\SaldosDasContas;

/**
 * Contas bancárias do perfil Pessoal (HU-07): saldos, o que é da mãe, reservas e o cadastro de
 * banco, carteira e pessoa. Recebe e responde; quem grava é a Action CadastrarConta.
 */
class ContasController extends AppController
{
    private const LISTA = '/pessoal/contas-bancarias';

    /**
     * @return void
     */
    public function index(): void
    {
        $this->set([
            'titulo' => 'Contas bancárias',
            'secao' => 'contas-bancarias',
            'resumo' => (new SaldosDasContas())->resumo(),
        ]);
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function nova(): ?Response
    {
        /** @var \Financeiro\Model\Entity\Conta $conta */
        $conta = $this->fetchTable('Financeiro.Contas')->newEmptyEntity();
        if ($this->request->is('post')) {
            $conta = (new CadastrarConta())->criar((array)$this->request->getData());
            if (!$conta->hasErrors()) {
                $this->Flash->sucesso('Conta cadastrada.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->formulario($conta, 'Nova conta');

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function editar(string $id): ?Response
    {
        /** @var \Financeiro\Model\Entity\Conta $conta */
        $conta = $this->fetchTable('Financeiro.Contas')->get((int)$id);
        if ($this->request->is('post')) {
            $conta = (new CadastrarConta())->editar((int)$id, (array)$this->request->getData());
            if (!$conta->hasErrors()) {
                $this->Flash->sucesso('Conta salva.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->formulario($conta, 'Editar conta');

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function arquivar(string $id): Response
    {
        (new CadastrarConta())->arquivar((int)$id);
        $this->Flash->sucesso('Conta arquivada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function reativar(string $id): Response
    {
        (new CadastrarConta())->reativar((int)$id);
        $this->Flash->sucesso('Conta reativada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * Apaga a conta sem movimentação; com movimentação, volta para a edição com o aviso.
     *
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function apagar(string $id): Response
    {
        try {
            (new CadastrarConta())->apagar((int)$id);
        } catch (ContaComMovimentacaoException $erro) {
            $this->Flash->erro($erro->getMessage());

            return $this->redirect(self::LISTA . '/' . (int)$id . '/editar');
        }
        $this->Flash->sucesso('Conta apagada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * Formulário de nova conta e de edição, com as opções de tipo, banco e onde o dinheiro da
     * pessoa fica (bancos e carteira ativos do perfil, menos a própria conta).
     */
    private function formulario(Conta $conta, string $titulo): void
    {
        $tipos = [];
        foreach ($conta->isNew() ? TipoConta::cadastraveis() : TipoConta::cases() as $tipo) {
            $tipos[$tipo->value] = $tipo->rotulo();
        }
        $bancos = [];
        foreach (Banco::cases() as $banco) {
            $bancos[$banco->value] = $banco->rotulo();
        }
        $guardaDinheiro = $this->fetchTable('Financeiro.Contas')->find('comSaldo')
            ->find('list', valueField: 'nome')
            ->orderBy(['Contas.id' => 'ASC']);
        if (!$conta->isNew()) {
            $guardaDinheiro->where(['Contas.id !=' => $conta->id]);
        }

        $this->set([
            'titulo' => $titulo,
            'secao' => 'contas-bancarias',
            'conta' => $conta,
            'tipos' => $tipos,
            'bancos' => $bancos,
            'guardaDinheiro' => $guardaDinheiro->toArray(),
        ]);
        $this->viewBuilder()->setTemplate('formulario');
    }
}
