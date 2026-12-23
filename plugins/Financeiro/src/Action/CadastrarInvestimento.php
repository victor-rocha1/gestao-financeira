<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Datas;
use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\InvestimentoRecusadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Investimento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Model\Table\ContasTable;
use Financeiro\Model\Table\InvestimentosTable;
use Financeiro\Service\SaldosDasContas;

/**
 * Cadastro das aplicações do perfil aberto (HU-21). A conta do tipo investimento (nome e banco)
 * e a linha de investimentos (tipo, objetivo, resgate e vencimento) são gravadas juntas, como
 * no cartão. O valor aplicado é opcional: com ele, sai de um banco ou da carteira num aporte,
 * gravado pela AplicarOuResgatar na mesma transação. O saldo nunca é digitado nem editado.
 *
 * Parte da aplicação pode ser de outra pessoa (HU-25), em porcentagem. Ela só muda enquanto não
 * há registros: depois, os que já foram divididos ficariam errados.
 *
 * Excluir é reversível: os registros do investimento saem dos cálculos (o dinheiro volta à
 * conta de onde saiu), a conta é arquivada e renomeada para liberar o nome, e o histórico
 * guarda como estava. Restaurar (o Desfazer) devolve tudo.
 */
final class CadastrarInvestimento
{
    use LocatorAwareTrait;

    private const CAMPOS = ['tipo', 'objetivo_id', 'pessoa_conta_id', 'parte_pessoa', 'resgate', 'vence_em', 'conta'];

    /**
     * Campos digitados que voltam ao formulário quando há erro.
     */
    private const DIGITADOS = ['nome', 'banco', 'valor', 'conta_origem_id', 'data'];

    private readonly DateTime $agora;

    /**
     * @param \Financeiro\Action\GravarLancamento $gravar Grava o aporte e exclui os registros.
     * @param \Cake\I18n\Date $hoje O dia de hoje no fuso America/Sao_Paulo.
     * @param int|null $usuarioId Quem grava, para o histórico.
     * @param \Cake\I18n\DateTime|null $agora A hora da exclusão. Vazio: a hora atual.
     */
    public function __construct(
        private readonly GravarLancamento $gravar,
        private readonly Date $hoje,
        private readonly ?int $usuarioId = null,
        ?DateTime $agora = null,
    ) {
        $this->agora = $agora ?? DateTime::now();
    }

    /**
     * @param array<string, mixed> $dados Os campos do formulário, com `chave_envio`.
     * @throws \Financeiro\Action\Exception\EnvioRepetidoException
     */
    public function criar(array $dados): Investimento
    {
        $investimento = $this->investimentos()->newEntity($this->preparar($dados, true), $this->opcoes(true));
        // Antes dos erros: pôr um campo na entidade apaga o erro dele.
        $this->devolverDigitados($investimento, $dados);
        $aplicacao = $this->aplicacao($dados, $investimento);
        if ($investimento->hasErrors()) {
            $this->errosDaConta($investimento);

            return $investimento;
        }
        try {
            $this->investimentos()->getConnection()->transactional(function () use ($investimento, $aplicacao, $dados): bool {
                if (!$this->investimentos()->save($investimento)) {
                    return false;
                }
                if ($aplicacao !== null) {
                    (new AplicarOuResgatar($this->gravar, $this->hoje))->aplicar([
                        'chave_envio' => $dados['chave_envio'] ?? null,
                        'data' => $aplicacao['data'],
                        'descricao' => 'Aplicação inicial',
                        'valor_centavos' => $aplicacao['valor'],
                        'conta_id' => $aplicacao['origem'],
                        'investimento_id' => $investimento->id,
                    ]);
                }

                return true;
            });
        } catch (EnvioRepetidoException $repetido) {
            throw $repetido;
        } catch (LancamentoRecusadoException $recusado) {
            // A transação foi desfeita: o investimento volta ao formulário como novo, com o
            // digitado e o motivo no campo do valor.
            foreach ([$investimento, $investimento->conta] as $entidade) {
                $entidade?->setNew(true);
                $entidade?->unset('id');
            }
            $investimento->setError('valor', [$recusado->getMessage()]);
        }
        $this->errosDaConta($investimento);

        return $investimento;
    }

    /**
     * Troca nome, banco, tipo, objetivo, resgate e vencimento e, sem registros, a parte de outra
     * pessoa. O saldo fica como está.
     *
     * @param array<string, mixed> $dados
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    public function editar(int $id, array $dados): Investimento
    {
        $investimento = $this->investimentos()->patchEntity($this->buscar($id), $this->preparar($dados, false), $this->opcoes(false));
        if (($investimento->isDirty('pessoa_conta_id') || $investimento->isDirty('parte_pessoa')) && $this->temRegistros($investimento)) {
            $investimento->setError('pessoa_conta_id', ['A parte não muda depois do primeiro registro. Se errou, exclua a aplicação e cadastre de novo.']);
        }
        $this->devolverDigitados($investimento, $dados);
        if (!$investimento->hasErrors()) {
            $this->investimentos()->getConnection()->transactional(fn(): bool => (bool)$this->investimentos()->save($investimento));
        }
        $this->errosDaConta($investimento);

        return $investimento;
    }

    /**
     * Se a aplicação já teve algum lançamento. O excluído conta: ele volta pelo Desfazer, com a
     * divisão que tinha.
     */
    public function temRegistros(Investimento $investimento): bool
    {
        return $this->fetchTable('Financeiro.LinhasLancamento')->exists(['conta_id' => $investimento->conta_id]);
    }

    /**
     * Tira das listas a aplicação sem saldo.
     *
     * @throws \Financeiro\Action\Exception\InvestimentoRecusadoException Com saldo.
     */
    public function arquivar(int $id): void
    {
        $investimento = $this->buscar($id);
        if ((new SaldosDasContas())->saldoDe($investimento->conta_id) !== 0) {
            throw new InvestimentoRecusadoException('Esta aplicação ainda tem saldo: resgate tudo antes de arquivar.');
        }
        (new CadastrarConta($this->agora))->arquivar($investimento->conta_id);
    }

    /**
     * Devolve às listas uma aplicação arquivada.
     */
    public function reativar(int $id): void
    {
        (new CadastrarConta())->reativar($this->buscar($id)->conta_id);
    }

    /**
     * Tira o investimento e os registros dele. O Desfazer é o restaurar().
     *
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException O dinheiro da pessoa ficaria negativo.
     */
    public function excluir(int $id): Investimento
    {
        $investimento = $this->buscar($id);
        /** @var \Financeiro\Model\Entity\Conta $conta */
        $conta = $investimento->conta;
        $this->investimentos()->getConnection()->transactional(function () use ($investimento, $conta): void {
            $guardado = (new SaldosDasContas())->guardado();
            $excluidos = [];
            $editados = [];
            foreach ($this->registros($conta->id) as $lancamento) {
                // Rendimento da categoria, repartido com outra aplicação: sai só a parte desta.
                $semEla = $this->semAConta($lancamento, $conta->id);
                if ($semEla !== null) {
                    $editados[] = ['id' => $lancamento->id, 'versao' => $this->gravar->editar($lancamento->id, $lancamento->versao, $semEla)->versao];
                    continue;
                }
                $this->gravar->excluir($lancamento->id, $lancamento->versao);
                $excluidos[] = $lancamento->id;
            }
            $this->conferirPessoas($guardado);
            $antes = $this->retrato($investimento);
            $conta->set('nome', sprintf('%s (excluído %d)', mb_substr($conta->nome, 0, 60), $investimento->id));
            $conta->set('arquivada_em', $conta->arquivada_em ?? $this->agora);
            $this->contas()->saveOrFail($conta);
            $investimento->set('excluida_em', $this->agora);
            $this->investimentos()->saveOrFail($investimento);
            $this->registrar('excluiu', $investimento->id, $antes + ['lancamentos' => $excluidos, 'editados' => $editados], $this->retrato($investimento));
        });

        return $investimento;
    }

    /**
     * Desfaz a exclusão: o nome, o arquivamento e os registros voltam como estavam.
     *
     * @throws \Financeiro\Action\Exception\InvestimentoRecusadoException
     */
    public function restaurar(int $id): Investimento
    {
        $investimentos = $this->investimentos();
        /** @var \Financeiro\Model\Entity\Investimento $investimento */
        $investimento = $investimentos->find()->contain(['Contas'])->where(['Investimentos.id' => $id])->firstOrFail();
        $historico = $this->fetchTable('Financeiro.HistoricoAlteracoes');
        $exclusao = $historico->find()
            ->where([
                'HistoricoAlteracoes.entidade' => 'investimentos',
                'HistoricoAlteracoes.entidade_id' => $id,
                'HistoricoAlteracoes.acao' => 'excluiu',
            ])
            ->orderBy(['HistoricoAlteracoes.id' => 'DESC'])
            ->first();
        $antes = $exclusao?->get('antes');
        if ($investimento->excluida_em === null || !is_array($antes)) {
            throw new InvestimentoRecusadoException('Este investimento não está excluído.');
        }
        /** @var \Financeiro\Model\Entity\Conta $conta */
        $conta = $investimento->conta;
        $investimentos->getConnection()->transactional(function () use ($investimento, $conta, $antes): void {
            $guardado = (new SaldosDasContas())->guardado();
            $retrato = $this->retrato($investimento);
            $conta->set('nome', $antes['nome']);
            $conta->set('arquivada_em', $antes['arquivada_em'] === null ? null : new DateTime($antes['arquivada_em']));
            if (!$this->contas()->save($conta)) {
                throw new InvestimentoRecusadoException(sprintf(
                    'Já existe uma conta chamada %s. Troque o nome dela antes de desfazer.',
                    $antes['nome'],
                ));
            }
            $lancamentos = $this->fetchTable('Financeiro.Lancamentos');
            foreach ($antes['lancamentos'] as $lancamentoId) {
                /** @var \Financeiro\Model\Entity\Lancamento|null $lancamento */
                $lancamento = $lancamentos->find()->where(['Lancamentos.id' => $lancamentoId])->first();
                if ($lancamento !== null && $lancamento->deleted_at !== null) {
                    $this->gravar->restaurar($lancamento->id, $lancamento->versao);
                }
            }
            foreach ($antes['editados'] ?? [] as $editado) {
                // Só na versão que a exclusão gravou: outra edição (de outra aplicação) não é desta.
                /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
                $lancamento = $lancamentos->get($editado['id']);
                if ($lancamento->deleted_at !== null || $lancamento->versao !== $editado['versao']) {
                    throw new InvestimentoRecusadoException('O rendimento repartido com outra aplicação já mudou: não dá mais para desfazer.');
                }
                $this->gravar->desfazerEdicao($lancamento->id, $lancamento->versao);
            }
            $this->conferirPessoas($guardado);
            $investimento->set('excluida_em', null);
            $this->investimentos()->saveOrFail($investimento);
            $this->registrar('desfez', $investimento->id, $retrato, $this->retrato($investimento));
        });

        return $investimento;
    }

    /**
     * Recusa (e desfaz a transação) se o dinheiro de uma pessoa ficou negativo em alguma conta:
     * ela já usou o que saiu desta aplicação ou o que estava no banco (HU-25).
     *
     * @param array<int, array<int, int>> $antes SaldosDasContas::guardado() antes de mexer.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function conferirPessoas(array $antes): void
    {
        foreach ((new SaldosDasContas())->guardado() as $pessoa => $porConta) {
            foreach ($porConta as $conta => $valor) {
                if ($valor < 0 && $valor < ($antes[$pessoa][$conta] ?? 0)) {
                    throw new LancamentoRecusadoException(AplicarOuResgatar::DELA_JA_USADO);
                }
            }
        }
    }

    /**
     * O investimento do perfil aberto que não foi excluído, com a conta e o objetivo.
     *
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    public function buscar(int $id): Investimento
    {
        /** @var \Financeiro\Model\Entity\Investimento */
        return $this->investimentos()->find('naoExcluidos')
            ->contain(['Contas', 'Objetivos', 'Pessoas'])
            ->where(['Investimentos.id' => $id])
            ->firstOrFail();
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function preparar(array $dados, bool $novo): array
    {
        $conta = ['nome' => $dados['nome'] ?? '', 'banco' => $dados['banco'] ?? null];
        // Disponível para o dinheiro livre (HU-35), como na Abertura: só muda se o formulário mandar.
        if (array_key_exists('entra_no_livre', $dados)) {
            $conta['entra_no_livre'] = !empty($dados['entra_no_livre']);
        }
        if ($novo) {
            $conta['tipo'] = TipoConta::Investimento->value;
        }

        return [
            'conta' => $conta,
            'tipo' => $dados['tipo'] ?? null,
            'objetivo_id' => $dados['objetivo_id'] ?? null,
            'resgate' => $dados['resgate'] ?? null,
            'vence_em' => $dados['vence_em'] ?? null,
        ] + array_intersect_key($dados, ['pessoa_conta_id' => 1, 'parte_pessoa' => 1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function opcoes(bool $novo): array
    {
        return [
            'fields' => self::CAMPOS,
            'associated' => ['Contas' => [
                'validate' => 'investimento',
                'fields' => $novo ? ['nome', 'banco', 'tipo', 'entra_no_livre'] : ['nome', 'banco', 'entra_no_livre'],
            ]],
        ];
    }

    /**
     * O valor aplicado, a conta de onde sai e a data. Valor vazio: sem aplicação (o dinheiro
     * de antes de 2027 entra pela Abertura). Os erros vão para o investimento.
     *
     * @param array<string, mixed> $dados
     * @return array{valor: int, origem: int, data: \Cake\I18n\Date}|null
     */
    private function aplicacao(array $dados, Investimento $investimento): ?array
    {
        $texto = is_string($dados['valor'] ?? null) ? trim($dados['valor']) : '';
        if ($texto === '') {
            return null;
        }
        $valor = Dinheiro::deTexto($texto);
        if ($valor === null || $valor <= 0) {
            $investimento->setError('valor', ['Informe o valor aplicado, maior que zero.']);
        }
        $origem = $dados['conta_origem_id'] ?? null;
        if (!$this->contas()->guardaDinheiro($origem)) {
            $investimento->setError('conta_origem_id', ['Escolha a conta de onde saiu o dinheiro.']);
        }
        $data = $this->data($dados['data'] ?? null);
        if ($data === null) {
            $investimento->setError('data', ['Informe o dia da aplicação.']);
        } elseif ($data->greaterThan($this->hoje)) {
            $investimento->setError('data', ['Não é possível lançar com data futura.']);
        } elseif ($data->lessThan(new Date(GravarLancamento::INICIO))) {
            $investimento->setError('data', ['Antes de 01/01/2027, o valor entra pela Abertura.']);
        }
        if ($valor === null || $valor <= 0 || $data === null || !is_numeric($origem)) {
            return null;
        }

        return ['valor' => $valor, 'origem' => (int)$origem, 'data' => $data];
    }

    private function data(mixed $texto): ?Date
    {
        return is_string($texto) ? Datas::deTexto($texto) : null;
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function devolverDigitados(Investimento $investimento, array $dados): void
    {
        foreach (self::DIGITADOS as $campo) {
            if (array_key_exists($campo, $dados)) {
                $investimento->set($campo, is_string($dados[$campo]) ? $dados[$campo] : '', ['guard' => false]);
                $investimento->setDirty($campo, false);
            }
        }
    }

    /**
     * Os erros do nome e do banco aparecem nos campos do formulário.
     */
    private function errosDaConta(Investimento $investimento): void
    {
        foreach (['nome', 'banco'] as $campo) {
            $erros = $investimento->conta?->getError($campo) ?? [];
            if ($erros !== []) {
                $investimento->setError($campo, $erros);
            }
        }
    }

    /**
     * O rendimento repartido entre aplicações (HU-23) sem a parte de uma conta, para editar. O que
     * é de outra pessoa (HU-25) sai só do que está guardado nesta conta.
     * Vazio se o lançamento é de outro tipo ou só desta conta: esse sai inteiro.
     *
     * @return array<string, mixed>|null
     */
    private function semAConta(Lancamento $lancamento, int $contaId): ?array
    {
        if ($lancamento->tipo !== TipoLancamento::Rendimento->value) {
            return null;
        }
        $total = 0;
        $meu = 0;
        $contas = [];
        $daPessoa = [];
        $categoria = null;
        foreach ($lancamento->linhas as $linha) {
            if ($linha->categoria_id !== null) {
                $categoria = $linha;
            } elseif ($linha->guardado_em_conta_id !== null) {
                if ($linha->guardado_em_conta_id !== $contaId) {
                    $daPessoa[] = ['conta_id' => $linha->conta_id, 'valor_centavos' => $linha->valor_centavos, 'guardado_em_conta_id' => $linha->guardado_em_conta_id];
                    $meu += $linha->valor_centavos;
                }
            } elseif ($linha->conta_id !== $contaId) {
                $contas[] = ['conta_id' => $linha->conta_id, 'valor_centavos' => $linha->valor_centavos];
                $total += $linha->valor_centavos;
                $meu += $linha->valor_centavos;
            }
        }
        // Sem categoria, o rendimento coube todo à pessoa (HU-25): o que sobra também é dela.
        if ($contas === []) {
            return null;
        }

        return [
            'tipo' => $lancamento->tipo,
            'data' => $lancamento->data,
            'descricao' => $lancamento->descricao,
            'valor_total_centavos' => abs($total),
            'linhas' => [
                ...$contas,
                ...$daPessoa,
                ...($meu === 0 || $categoria === null ? [] : [['categoria_id' => $categoria->categoria_id, 'valor_centavos' => -$meu, 'competencia' => $categoria->competencia]]),
            ],
        ];
    }

    /**
     * Os lançamentos ativos com linha na conta do investimento.
     *
     * @return list<\Financeiro\Model\Entity\Lancamento>
     */
    private function registros(int $contaId): array
    {
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->select(['LinhasLancamento.lancamento_id'])
            ->where(['LinhasLancamento.conta_id' => $contaId]);

        /** @var list<\Financeiro\Model\Entity\Lancamento> */
        return $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where(['Lancamentos.id IN' => $linhas, 'Lancamentos.deleted_at IS' => null])
            ->orderBy(['Lancamentos.id' => 'ASC'])
            ->all()
            ->toList();
    }

    /**
     * @return array<string, mixed>
     */
    private function retrato(Investimento $investimento): array
    {
        return [
            'nome' => $investimento->conta?->nome,
            'arquivada_em' => $investimento->conta?->arquivada_em?->format('Y-m-d H:i:s'),
            'excluida_em' => $investimento->excluida_em?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<string, mixed> $antes
     * @param array<string, mixed> $depois
     */
    private function registrar(string $acao, int $id, array $antes, array $depois): void
    {
        $historico = $this->fetchTable('Financeiro.HistoricoAlteracoes');
        $registro = $historico->newEmptyEntity();
        $registro->patch([
            'user_id' => $this->usuarioId,
            'entidade' => 'investimentos',
            'entidade_id' => $id,
            'acao' => $acao,
            'antes' => $antes,
            'depois' => $depois,
        ], ['guard' => false]);
        $historico->saveOrFail($registro);
    }

    private function investimentos(): InvestimentosTable
    {
        /** @var \Financeiro\Model\Table\InvestimentosTable */
        return $this->fetchTable('Financeiro.Investimentos');
    }

    private function contas(): ContasTable
    {
        /** @var \Financeiro\Model\Table\ContasTable */
        return $this->fetchTable('Financeiro.Contas');
    }
}
