<?php
declare(strict_types=1);

namespace Victor\Controller;

use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\InvestimentoRecusadoException;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\Banco;
use Financeiro\Enum\ResgateInvestimento;
use Financeiro\Enum\TipoInvestimento;
use Financeiro\Model\Entity\Investimento;
use Financeiro\Service\ListaDeInvestimentos;

/**
 * Investimentos do perfil Pessoal: o cadastro, a edição, o arquivamento e a exclusão com
 * Desfazer (HU-21); a lista por banco e os detalhes (HU-22). Recebe e responde; quem grava é a
 * Action CadastrarInvestimento e quem calcula é a ListaDeInvestimentos.
 */
class InvestimentosController extends AppController
{
    private const LISTA = '/pessoal/investimentos';

    /**
     * @return void
     */
    public function index(): void
    {
        $lista = new ListaDeInvestimentos();
        $this->set([
            'titulo' => 'Investimentos',
            'secao' => 'investimentos',
            'resumo' => $lista->resumo(Date::today()),
            'arquivados' => $lista->arquivados(),
        ]);
    }

    /**
     * Os detalhes de uma aplicação (HU-22). Excluída ou de outro perfil: 404.
     *
     * @param string $id
     * @return void
     */
    public function ver(string $id): void
    {
        $detalhe = (new ListaDeInvestimentos())->detalhe((int)$id, Date::today());
        /** @var \Financeiro\Model\Entity\Investimento $investimento */
        $investimento = $detalhe['investimento'];
        $banco = Banco::tryFrom((string)$investimento->conta?->banco);
        $tipo = TipoInvestimento::tryFrom($investimento->tipo) ?? TipoInvestimento::Outro;
        $this->set([
            'titulo' => (string)$investimento->conta?->nome,
            'subtitulo' => ($banco === null ? '' : 'Banco ' . $banco->rotulo() . ', ') . $tipo->rotulo(),
            'secao' => 'investimentos',
            'voltar' => self::LISTA,
            'detalhe' => $detalhe,
        ]);
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function novo(): ?Response
    {
        /** @var \Financeiro\Model\Entity\Investimento $investimento */
        $investimento = $this->fetchTable('Financeiro.Investimentos')->newEmptyEntity();
        $investimento->patch(['data' => Date::today()->format('Y-m-d'), 'resgate' => ResgateInvestimento::NoDia->value]);
        $chave = Text::uuid();
        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            try {
                $investimento = $this->cadastrar()->criar(['chave_envio' => $chave] + $dados);
                if (!$investimento->hasErrors()) {
                    $this->Flash->sucesso('Investimento cadastrado.');

                    return $this->redirect(self::LISTA);
                }
                $this->avisarErros($investimento);
            } catch (EnvioRepetidoException $repetido) {
                $this->Flash->info('Este investimento já foi cadastrado.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->formulario($investimento, 'Novo investimento', $chave);

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function editar(string $id): ?Response
    {
        $cadastrar = $this->cadastrar();
        $investimento = $cadastrar->buscar((int)$id);
        $investimento->patch(['nome' => $investimento->conta?->nome, 'banco' => $investimento->conta?->banco]);
        if ($this->request->is('post')) {
            $investimento = $cadastrar->editar((int)$id, (array)$this->request->getData());
            if (!$investimento->hasErrors()) {
                $this->Flash->sucesso('Investimento salvo.');

                return $this->redirect(self::LISTA);
            }
            $this->avisarErros($investimento);
        }
        $this->formulario($investimento, 'Editar investimento', null);

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function arquivar(string $id): Response
    {
        try {
            $this->cadastrar()->arquivar((int)$id);
            $this->Flash->sucesso('Investimento arquivado.');
        } catch (InvestimentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());

            return $this->redirect(self::LISTA . "/$id/editar");
        }

        return $this->redirect(self::LISTA);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function reativar(string $id): Response
    {
        $this->cadastrar()->reativar((int)$id);
        $this->Flash->sucesso('Investimento reativado.');

        return $this->redirect(self::LISTA);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function excluir(string $id): Response
    {
        try {
            $investimento = $this->cadastrar()->excluir((int)$id);
        } catch (LancamentoRecusadoException | LancamentoDesatualizadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());

            return $this->redirect(self::LISTA . "/$id/editar");
        }
        $this->Flash->sucesso('Investimento excluído.', [
            'params' => ['desfazer' => self::LISTA . "/{$investimento->id}/restaurar"],
        ]);

        return $this->redirect(self::LISTA);
    }

    /**
     * O Desfazer da exclusão.
     *
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function restaurar(string $id): Response
    {
        try {
            $this->cadastrar()->restaurar((int)$id);
            $this->Flash->sucesso('Exclusão desfeita.');
        } catch (InvestimentoRecusadoException | LancamentoRecusadoException | LancamentoDesatualizadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());
        }

        return $this->redirect(self::LISTA);
    }

    private function cadastrar(): CadastrarInvestimento
    {
        $hoje = Date::today();

        return new CadastrarInvestimento(new GravarLancamento($hoje, $this->usuarioId()), $hoje, $this->usuarioId());
    }

    private function avisarErros(Investimento $investimento): void
    {
        $erros = count(array_intersect_key($investimento->getErrors(), array_flip([
            'nome', 'banco', 'tipo', 'objetivo_id', 'resgate', 'vence_em', 'valor', 'conta_origem_id', 'data',
        ])));
        $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
    }

    /**
     * Formulário de novo investimento e de edição: bancos, tipos, objetivos, resgates e as
     * contas de onde sai a aplicação inicial (bancos e carteira ativos do perfil).
     */
    private function formulario(Investimento $investimento, string $titulo, ?string $chave): void
    {
        $bancos = [];
        foreach (Banco::cases() as $banco) {
            $bancos[$banco->value] = $banco->rotulo();
        }
        $objetivos = $this->fetchTable('Financeiro.Categorias')->find('list', valueField: 'nome')
            ->where(['Categorias.grupo' => 'objetivo', 'Categorias.arquivada_em IS' => null])
            ->orderBy(['Categorias.ordem' => 'ASC', 'Categorias.id' => 'ASC'])
            ->toArray();
        // O objetivo arquivado continua no select da aplicação que já o usa: salvar não o perde.
        $atual = $investimento->objetivo;
        if ($atual !== null && !isset($objetivos[$atual->id])) {
            $objetivos[$atual->id] = $atual->nome . ' (arquivado)';
        }
        $this->set([
            'titulo' => $titulo,
            'secao' => 'investimentos',
            'voltar' => self::LISTA,
            'investimento' => $investimento,
            'chave' => $chave,
            'hoje' => Date::today(),
            'bancos' => $bancos,
            'tipos' => TipoInvestimento::opcoes(),
            'resgates' => ResgateInvestimento::opcoes(),
            'objetivos' => $objetivos,
            'contasOrigem' => $this->fetchTable('Financeiro.Contas')->find('comSaldo')
                ->find('list', valueField: 'nome')
                ->orderBy(['Contas.id' => 'ASC'])
                ->toArray(),
        ]);
        $this->viewBuilder()->setTemplate('formulario');
    }
}
