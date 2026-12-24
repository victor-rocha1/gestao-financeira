<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use App\Apoio\Formatador;
use Cake\Http\Response;
use Cake\I18n\Date;
use Financeiro\Action\CadastrarRecorrencia;
use Financeiro\Action\DefinirLimite;
use Financeiro\Action\Exception\MarcaRecusadaException;
use Financeiro\Action\MarcarRecorrencia;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Model\Entity\Recorrencia;
use Financeiro\Service\OpcoesDaContaFixa;

/**
 * Contas fixas e assinaturas do checklist do mês (HU-31; na empresa, as dos Pagamentos, HU-33
 * F6): a lista e o cadastro, que ficam em Configurações, e a marca à mão, que vem do Início.
 * Arquivar e marcar, só por POST. Igual nos dois perfis: as telas são os elementos
 * Financeiro.contas_fixas e Financeiro.formulario_conta_fixa.
 */
trait TelaDeContasFixas
{
    use VoltaParaATela;

    private function enderecoDaLista(): string
    {
        return $this->enderecoDoPerfil() . '/contas-fixas';
    }

    /**
     * As que valem neste mês ou nos próximos; as arquivadas antes saem da lista.
     */
    public function index(): void
    {
        $mes = DefinirLimite::primeiroMes(Date::today());
        $itens = $this->fetchTable('Financeiro.Recorrencias')->find()
            ->contain(['Contas', 'Investimentos.Contas'])
            ->where(['OR' => ['Recorrencias.termina_em IS' => null, 'Recorrencias.termina_em >=' => $mes]])
            ->orderBy(['Recorrencias.dia_vencimento' => 'ASC', 'Recorrencias.id' => 'ASC'])
            ->all()
            ->toList();
        $assinatura = fn(Recorrencia $item): bool => $item->get('tipo') === TipoRecorrencia::Assinatura->value;

        $this->set([
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'titulo' => 'Contas fixas e assinaturas',
            'subtitulo' => 'O que eu confiro todo mês',
            'secao' => 'configuracoes',
            'voltar' => $this->enderecoDoPerfil() . '/configuracoes',
            'contas' => array_values(array_filter($itens, fn(Recorrencia $item): bool => !$assinatura($item))),
            'assinaturas' => array_values(array_filter($itens, $assinatura)),
        ]);
    }

    /**
     * O tipo vem do endereço (?tipo=): a escolha é por links, e o formulário mostra só os
     * campos dele.
     */
    public function novo(): ?Response
    {
        $pedido = $this->request->is('post') ? $this->request->getData('tipo') : $this->request->getQuery('tipo');
        $tipo = TipoRecorrencia::tryFrom(is_string($pedido) ? $pedido : '') ?? TipoRecorrencia::ContaFixa;
        /** @var \Financeiro\Model\Entity\Recorrencia $recorrencia */
        $recorrencia = $this->fetchTable('Financeiro.Recorrencias')->newEntity(['tipo' => $tipo->value, 'inicia_em' => DefinirLimite::primeiroMes(Date::today())], ['validate' => false]);
        if ($this->request->is('post')) {
            $recorrencia = $this->cadastrar()->criar(['tipo' => $tipo->value] + (array)$this->request->getData());
            if (!$recorrencia->hasErrors()) {
                $this->Flash->sucesso($recorrencia->get('nome') . ' cadastrada.');

                return $this->redirect($this->enderecoDaLista());
            }
            $this->avisarErros($recorrencia);
        }
        $this->formulario($recorrencia, $tipo, 'Nova conta fixa');

        return null;
    }

    /**
     * Aberta do Início ou de Contas a pagar (`?volta=`), volta para lá ao salvar.
     *
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function editar(string $id): ?Response
    {
        $recorrencia = $this->cadastrar()->buscar((int)$id);
        $tipo = TipoRecorrencia::from((string)$recorrencia->get('tipo'));
        if ($this->request->is('post')) {
            $recorrencia = $this->cadastrar()->editar((int)$id, (array)$this->request->getData());
            if (!$recorrencia->hasErrors()) {
                $valor = $tipo === TipoRecorrencia::Fatura ? '' : ': ' . Formatador::formatarMoeda((int)$recorrencia->get('valor_centavos'));
                $this->Flash->sucesso($recorrencia->get('nome') . ' salva' . $valor . '.');

                return $this->redirect($this->telaDeVolta($this->enderecoDaLista()));
            }
            $this->avisarErros($recorrencia);
        }
        $this->formulario($recorrencia, $tipo, 'Editar: ' . $recorrencia->get('nome'));

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function arquivar(string $id): Response
    {
        $recorrencia = $this->cadastrar()->arquivar((int)$id);
        $this->Flash->sucesso($recorrencia->get('nome') . ' arquivada. Sai da lista a partir do mês que vem.');

        return $this->redirect($this->enderecoDaLista());
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function marcar(string $id): Response
    {
        return $this->marcarOuDesmarcar((int)$id, true);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function desmarcar(string $id): Response
    {
        return $this->marcarOuDesmarcar((int)$id, false);
    }

    /**
     * Marca ou desmarca à mão e volta ao Início com o aviso (ou o motivo da recusa).
     *
     * @param int $id
     * @param bool $marcar
     * @return \Cake\Http\Response
     */
    private function marcarOuDesmarcar(int $id, bool $marcar): Response
    {
        $nome = (string)$this->fetchTable('Financeiro.Recorrencias')->get($id)->get('nome');
        try {
            $acao = new MarcarRecorrencia(Date::today());
            $marcar ? $acao->marcar($id) : $acao->desmarcar($id);
            $this->Flash->sucesso($marcar ? "$nome marcada como paga." : "$nome desmarcada.");
        } catch (MarcaRecusadaException $recusa) {
            $this->Flash->erro($recusa->getMessage());
        }

        return $this->redirect($this->enderecoDoPerfil());
    }

    /**
     * @return \Financeiro\Action\CadastrarRecorrencia
     */
    private function cadastrar(): CadastrarRecorrencia
    {
        return new CadastrarRecorrencia(Date::today());
    }

    /**
     * @param \Financeiro\Model\Entity\Recorrencia $recorrencia
     * @return void
     */
    private function avisarErros(Recorrencia $recorrencia): void
    {
        $erros = count(array_intersect_key($recorrencia->getErrors(), array_flip(['tipo', 'nome', 'valor', 'dia_vencimento', 'categoria_id', 'conta_id', 'investimento_id', 'primeiro_mes', 'ultimo_mes'])));
        $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', max(1, $erros), $erros > 1 ? 'campos' : 'campo'));
    }

    private function formulario(Recorrencia $recorrencia, TipoRecorrencia $tipo, string $titulo): void
    {
        $this->set([
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'titulo' => $titulo,
            'secao' => 'configuracoes',
            'voltar' => $this->telaDeVolta($this->enderecoDaLista()),
            'recorrencia' => $recorrencia,
            // Não `tipo`: o element() junta as variáveis da tela, e `tipo` é parâmetro dos elementos.
            'escolhido' => $tipo,
        ] + (new OpcoesDaContaFixa())->ler($recorrencia));
        $this->render('formulario');
    }
}
