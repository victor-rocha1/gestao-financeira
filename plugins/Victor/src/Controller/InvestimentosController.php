<?php
declare(strict_types=1);

namespace Victor\Controller;

use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use App\Apoio\Formatador;
use Cake\Utility\Text;
use Financeiro\Action\AplicarOuResgatar;
use Financeiro\Action\AtualizarSaldoDoInvestimento;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\InvestimentoRecusadoException;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\Banco;
use Financeiro\Enum\ResgateInvestimento;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoInvestimento;
use Financeiro\Form\AplicacaoForm;
use Financeiro\Form\SaldoDoInvestimentoForm;
use Financeiro\Model\Entity\Investimento;
use Financeiro\Service\ListaDeInvestimentos;
use Financeiro\Service\SaldosDasContas;

/**
 * Investimentos do perfil Pessoal: o cadastro, a edição, o arquivamento e a exclusão com
 * Desfazer (HU-21); a lista por banco e os detalhes (HU-22); o Atualizar saldo e a exclusão do
 * último saldo, com Desfazer (HU-23); aplicar e resgatar (HU-24); a parte de outra pessoa
 * (HU-25). Recebe e responde; quem grava
 * são as Actions CadastrarInvestimento, AtualizarSaldoDoInvestimento e AplicarOuResgatar e quem
 * calcula é a ListaDeInvestimentos.
 */
class InvestimentosController extends AppController
{
    private const LISTA = '/pessoal/investimentos';

    /**
     * @return void
     */
    public function index(): void
    {
        $this->lista(null, Text::uuid());
    }

    /**
     * Os detalhes de uma aplicação (HU-22). Excluída ou de outro perfil: 404.
     *
     * @param string $id
     * @return void
     */
    public function ver(string $id): void
    {
        $this->detalhes((int)$id, null, Text::uuid());
    }

    /**
     * Atualizar saldo (HU-23, POST do modal), por categoria: a diferença entra como rendimento.
     * Dos detalhes (com o id), a categoria é a da aplicação e volta para eles; da lista, ela vem
     * escolhida no formulário e volta para a lista. Com erro de validação, a tela volta com o
     * modal aberto e o que foi digitado.
     *
     * @param string|null $id
     * @return \Cake\Http\Response|null
     */
    public function atualizarSaldo(?string $id = null): ?Response
    {
        $categorias = $this->categorias();
        $dados = (array)$this->request->getData();
        if ($id !== null) {
            // Excluída ou de outro perfil: 404, como nos detalhes.
            $investimento = (new ListaDeInvestimentos())->detalhe((int)$id, Date::today())['investimento'];
            $dados['categoria'] = ListaDeInvestimentos::categoriaDe($investimento);
            $categorias = $this->categoriasDa($investimento);
            if ($categorias === []) {
                $this->Flash->erro($investimento->conta?->arquivada_em === null
                    ? 'Esta aplicação não tem dinheiro: lance a aplicação antes de atualizar o saldo.'
                    : 'Reative a aplicação antes de atualizar o saldo.');

                return $this->redirect(self::LISTA . '/' . (int)$id);
            }
        }
        $volta = $id === null ? self::LISTA : self::LISTA . '/' . (int)$id;
        $chave = $this->chave($dados['chave_envio'] ?? null) ?? Text::uuid();
        if ((new GravarLancamento(Date::today()))->jaGravado($chave)) {
            $this->Flash->info('Este saldo já foi salvo.');

            return $this->redirect($volta);
        }
        $form = $this->formDoSaldo($categorias);
        if (!$form->validate($dados)) {
            $erros = count($form->getErrors());
            $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
            $form->setData($dados);
            if ($id === null) {
                $this->lista($form, $chave);

                return $this->render('index');
            }
            $this->detalhes((int)$id, $form, $chave);

            return $this->render('ver');
        }
        try {
            $lancamento = $this->atualizar()->atualizar((string)$dados['categoria'], SaldoDoInvestimentoForm::centavos($dados), $chave);
            $this->Flash->sucesso('Saldo atualizado', [
                'params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/desfazer'],
            ]);
        } catch (EnvioRepetidoException) {
            $this->Flash->info('Este saldo já foi salvo.');
        } catch (InvestimentoRecusadoException | LancamentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());
        }

        return $this->redirect($volta);
    }

    /**
     * Exclui o último saldo informado (HU-23), com Desfazer.
     *
     * @param string $id
     * @param string $lancamento
     * @return \Cake\Http\Response
     */
    public function excluirSaldo(string $id, string $lancamento): Response
    {
        try {
            $excluido = $this->atualizar()->excluir((int)$id, (int)$lancamento);
            $this->Flash->sucesso('Saldo excluído.', [
                'params' => ['desfazer' => '/pessoal/lancamentos/' . $excluido->id . '/restaurar'],
            ]);
        } catch (InvestimentoRecusadoException | LancamentoRecusadoException | LancamentoDesatualizadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());
        }

        return $this->redirect(self::LISTA . '/' . (int)$id);
    }

    /**
     * Aplicar e resgatar (HU-24), uma aba por endereço, com Desfazer. `?investimento=` já deixa
     * a aplicação escolhida; ao salvar, volta para os detalhes dela.
     *
     * @param string $aba
     * @return \Cake\Http\Response|null
     */
    public function movimentar(string $aba): ?Response
    {
        if (!in_array($aba, AplicacaoForm::ABAS, true)) {
            throw new NotFoundException();
        }
        $hoje = Date::today();
        $form = new AplicacaoForm($hoje, $aba);
        $chave = Text::uuid();
        $resgatar = $aba === AplicacaoForm::RESGATAR;
        $aplicacoes = array_values(array_filter(
            (new ListaDeInvestimentos())->ativos(),
            fn(array $item): bool => !$resgatar || $item['saldo'] > 0,
        ));
        $pedida = $this->request->getQuery('investimento');
        $escolhida = is_string($pedida) && ctype_digit($pedida) ? (int)$pedida : null;

        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            $form->setData($dados);
            // O segundo toque no resgate já não acharia saldo: antes de validar, vê se já salvou.
            if ((new GravarLancamento($hoje))->jaGravado($chave)) {
                $this->Flash->info('Este lançamento já foi gravado.');

                return $this->redirect(self::LISTA . '/' . (int)($dados['investimento_id'] ?? 0));
            }
            if ($form->validate($dados)) {
                $limpo = ['chave_envio' => $chave] + AplicacaoForm::limpar($dados);
                $volta = self::LISTA . '/' . $limpo['investimento_id'];
                try {
                    $acao = new AplicarOuResgatar(new GravarLancamento($hoje, $this->usuarioId()), $hoje);
                    $lancamento = $resgatar ? $acao->resgatar($limpo) : $acao->aplicar($limpo);
                    $this->Flash->sucesso($resgatar ? 'Resgate salvo' : 'Aplicação salva', [
                        'params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/desfazer'],
                    ]);

                    return $this->redirect($volta);
                } catch (EnvioRepetidoException $repetido) {
                    $this->Flash->info($repetido->getMessage());

                    return $this->redirect($volta);
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $erros = count($form->getErrors());
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
            }
        } else {
            $form->setData(['data' => $hoje->format('Y-m-d'), 'investimento_id' => $escolhida]);
        }

        $this->set([
            'titulo' => 'Aplicar ou resgatar',
            'secao' => 'investimentos',
            'voltar' => $escolhida === null ? self::LISTA : self::LISTA . "/$escolhida",
            'form' => $form,
            'aba' => $aba,
            'escolhida' => $escolhida,
            'hoje' => $hoje,
            'chave' => $chave,
            'contas' => (new SaldosDasContas())->resumo()['contas'],
            'aplicacoes' => $aplicacoes,
            'umaPessoa' => $this->umaPessoa(),
        ]);

        return null;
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

    /**
     * A tela Investimentos (HU-22), com o modal Atualizar saldo (HU-23): aberto quando vem o
     * formulário com erro.
     */
    private function lista(?SaldoDoInvestimentoForm $form, string $chave): void
    {
        $lista = new ListaDeInvestimentos();
        $categorias = $this->categorias();
        $this->set([
            'titulo' => 'Investimentos',
            'secao' => 'investimentos',
            'resumo' => $lista->resumo(Date::today()),
            'arquivados' => $lista->arquivados(),
            'umaPessoa' => $this->umaPessoa(),
            'hoje' => Date::today(),
            'categorias' => $categorias,
            'formDoSaldo' => $form ?? $this->formDoSaldo($categorias),
            'abrirSaldo' => $form !== null,
            'chave' => $chave,
        ]);
    }

    /**
     * Os detalhes de uma aplicação (HU-22), com o modal Atualizar saldo (HU-23): aberto quando
     * vem o formulário com erro.
     */
    private function detalhes(int $id, ?SaldoDoInvestimentoForm $form, string $chave): void
    {
        $detalhe = (new ListaDeInvestimentos())->detalhe($id, Date::today());
        /** @var \Financeiro\Model\Entity\Investimento $investimento */
        $investimento = $detalhe['investimento'];
        $banco = Banco::tryFrom((string)$investimento->conta?->banco);
        $tipo = TipoInvestimento::tryFrom($investimento->tipo) ?? TipoInvestimento::Outro;
        $categorias = $this->categoriasDa($investimento);
        $this->set([
            'titulo' => (string)$investimento->conta?->nome,
            'subtitulo' => ($banco === null ? '' : 'Banco ' . $banco->rotulo() . ', ') . $tipo->rotulo(),
            'secao' => 'investimentos',
            'voltar' => self::LISTA,
            'detalhe' => $detalhe,
            'umaPessoa' => $this->umaPessoa(),
            'hoje' => Date::today(),
            'categorias' => $categorias,
            'ultimoSaldo' => AtualizarSaldoDoInvestimento::ultimoSaldo($detalhe['registros']),
            'formDoSaldo' => $form ?? $this->formDoSaldo($categorias),
            'abrirSaldo' => $form !== null,
            'chave' => $chave,
        ]);
    }

    /**
     * As categorias do Atualizar saldo, com a data já escrita ("10 de maio").
     *
     * @return array<string, array{nome: string, saldo: int, desde: string, aplicacoes: array<int, int>, nomes: list<string>}>
     */
    private function categorias(): array
    {
        return array_map(
            fn(array $item): array => ['desde' => Formatador::formatarData($item['desde'])] + $item,
            (new ListaDeInvestimentos())->atualizaveis(),
        );
    }

    /**
     * A categoria de uma aplicação, se ela entra na conta: arquivada ou sem dinheiro, vazio
     * (mesmo que outra aplicação da mesma categoria se atualize).
     *
     * @return array<string, array<string, mixed>>
     */
    private function categoriasDa(Investimento $investimento): array
    {
        return array_filter(
            $this->categorias(),
            fn(array $item): bool => isset($item['aplicacoes'][$investimento->id]),
        );
    }

    /**
     * @param array<string, array{nome: string, saldo: int, desde: string, aplicacoes: array<int, int>, nomes: list<string>}> $categorias
     */
    private function formDoSaldo(array $categorias): SaldoDoInvestimentoForm
    {
        return new SaldoDoInvestimentoForm(array_map(
            fn(array $item): array => ['saldo' => $item['saldo'], 'desde' => $item['desde']],
            $categorias,
        ));
    }

    private function atualizar(): AtualizarSaldoDoInvestimento
    {
        $hoje = Date::today();

        return new AtualizarSaldoDoInvestimento(new GravarLancamento($hoje, $this->usuarioId()), $hoje);
    }

    private function cadastrar(): CadastrarInvestimento
    {
        $hoje = Date::today();

        return new CadastrarInvestimento(new GravarLancamento($hoje, $this->usuarioId()), $hoje, $this->usuarioId());
    }

    private function avisarErros(Investimento $investimento): void
    {
        $erros = count(array_intersect_key($investimento->getErrors(), array_flip([
            'nome', 'banco', 'tipo', 'objetivo_id', 'pessoa_conta_id', 'parte_pessoa', 'resgate', 'vence_em', 'valor', 'conta_origem_id', 'data',
        ])));
        $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
    }

    /**
     * No Pessoal, a pessoa é a mãe (Figma). Com mais de uma cadastrada, as telas dizem o nome.
     */
    private function umaPessoa(): bool
    {
        return $this->fetchTable('Financeiro.Contas')->find()->where(['Contas.tipo' => TipoConta::Pessoa->value])->count() === 1;
    }

    /**
     * Formulário de novo investimento e de edição: bancos, tipos, objetivos, resgates, as
     * pessoas que podem ter parte (HU-25) e as contas de onde sai a aplicação inicial (bancos e
     * carteira ativos do perfil).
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
        $pessoas = $this->fetchTable('Financeiro.Contas')->find('list', valueField: 'nome')
            ->where(['Contas.tipo' => TipoConta::Pessoa->value, 'Contas.arquivada_em IS' => null])
            ->orderBy(['Contas.id' => 'ASC'])
            ->toArray();
        $dona = $investimento->pessoa;
        if ($dona !== null && !isset($pessoas[$dona->id])) {
            $pessoas[$dona->id] = $dona->nome . ' (arquivada)';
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
            'pessoas' => $pessoas,
            'umaPessoa' => $this->umaPessoa(),
            'parteTravada' => !$investimento->isNew() && $this->cadastrar()->temRegistros($investimento),
            'contasOrigem' => $this->fetchTable('Financeiro.Contas')->find('comSaldo')
                ->find('list', valueField: 'nome')
                ->orderBy(['Contas.id' => 'ASC'])
                ->toArray(),
        ]);
        $this->viewBuilder()->setTemplate('formulario');
    }
}
