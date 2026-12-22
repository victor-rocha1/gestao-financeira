<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use Cake\Http\Response;
use Cake\I18n\Date;
use Financeiro\Action\CadastrarRecorrencia;
use Financeiro\Action\DefinirLimite;
use Financeiro\Action\Exception\MarcaRecusadaException;
use Financeiro\Action\MarcarRecorrencia;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Model\Entity\Recorrencia;
use Financeiro\Service\ListaDeCartoes;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeInvestimentos;

/**
 * Contas fixas e assinaturas do checklist do mês (HU-31; na empresa, as dos Pagamentos, HU-33
 * F6): a lista e o cadastro, que ficam em Configurações, e a marca à mão, que vem do Início.
 * Arquivar e marcar, só por POST. Igual nos dois perfis: as telas são os elementos
 * Financeiro.contas_fixas e Financeiro.formulario_conta_fixa.
 */
trait TelaDeContasFixas
{
    /**
     * O endereço do perfil, como `/pessoal` ou `/vr` (no AppController de cada perfil).
     */
    abstract protected function enderecoDoPerfil(): string;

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
        $recorrencia = $this->fetchTable('Financeiro.Recorrencias')->newEntity(['tipo' => $tipo->value], ['validate' => false]);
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
                $this->Flash->sucesso($recorrencia->get('nome') . ' salva.');

                return $this->redirect($this->enderecoDaLista());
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
        $erros = count(array_intersect_key($recorrencia->getErrors(), array_flip(['tipo', 'nome', 'valor', 'dia_vencimento', 'categoria_id', 'conta_id', 'investimento_id'])));
        $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', max(1, $erros), $erros > 1 ? 'campos' : 'campo'));
    }

    /**
     * As opções dos selects: categorias de gasto (a principal e as subcategorias), contas e
     * cartões ativos, os cartões para a fatura e os investimentos ativos.
     */
    private function formulario(Recorrencia $recorrencia, TipoRecorrencia $tipo, string $titulo): void
    {
        $categorias = [];
        foreach ((new ListaDeCategorias())->resumo()['gastos'] as $item) {
            $grupo = [(int)$item['categoria']->id => (string)$item['categoria']->nome];
            foreach ($item['subcategorias'] as $sub) {
                $grupo[(int)$sub->id] = $item['categoria']->nome . ': ' . $sub->nome;
            }
            $categorias[(string)$item['categoria']->nome] = $grupo;
        }
        $contas = $this->fetchTable('Financeiro.Contas')->find('list', valueField: 'nome')
            ->where(['Contas.tipo IN' => [TipoConta::Banco->value, TipoConta::Carteira->value], 'Contas.arquivada_em IS' => null])
            ->orderBy(['Contas.id' => 'ASC'])
            ->toArray();
        $cartoes = [];
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            $cartoes[(int)$cartao->conta_id] = (string)$cartao->conta?->nome;
        }
        // A conta (ou o cartão) já arquivada continua na lista, para não sumir sem aviso ao
        // salvar: aparece escolhida, e o salvar pede uma ativa.
        $atual = $recorrencia->get('conta');
        if ($atual !== null && !isset($contas[(int)$atual->id]) && !isset($cartoes[(int)$atual->id])) {
            $nome = $atual->nome . ' (arquivada)';
            if ($atual->tipo === TipoConta::Cartao->value) {
                $cartoes[(int)$atual->id] = $nome;
            } else {
                $contas[(int)$atual->id] = $nome;
            }
        }
        $investimentos = [];
        foreach ((new ListaDeInvestimentos())->ativos() as $item) {
            $investimentos[(int)$item['investimento']->id] = (string)$item['investimento']->conta?->nome;
        }

        $this->set([
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'titulo' => $titulo,
            'secao' => 'configuracoes',
            'voltar' => $this->enderecoDaLista(),
            'recorrencia' => $recorrencia,
            // Não `tipo`: o element() junta as variáveis da tela, e `tipo` é parâmetro dos elementos.
            'escolhido' => $tipo,
            'categorias' => $categorias,
            'ondePaga' => array_filter(['Contas' => $contas, 'Cartões' => $cartoes]),
            'cartoes' => $cartoes,
            'investimentos' => $investimentos,
        ]);
        $this->render('formulario');
    }
}
