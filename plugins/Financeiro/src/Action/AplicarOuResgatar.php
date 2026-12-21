<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ListaDeInvestimentos;

/**
 * Aplicar e resgatar (HU-24): o dinheiro vai de um banco ou da carteira para a aplicação e
 * volta. Nenhum dos dois é gasto nem receita; só o imposto retido no resgate, que entra como
 * gasto da categoria Financeiro. Grava pela GravarLancamento (tudo ou nada, envio repetido
 * recusado).
 *
 * Duas regras protegem o saldo da aplicação: ele nunca fica negativo, e nada muda antes de um
 * saldo informado (HU-23), que já contou com tudo o que veio antes dele. Valem também ao
 * excluir e ao desfazer.
 *
 * Campos: `valor_centavos` (no resgate, o bruto), `data` (Date), `descricao`, `conta_id`,
 * `investimento_id`, `chave_envio` e, no resgate, `imposto_centavos`.
 */
final class AplicarOuResgatar
{
    use LocatorAwareTrait;

    /**
     * Categoria principal de gasto do imposto, criada se o perfil não tiver uma com este nome.
     */
    public const CATEGORIA_DO_IMPOSTO = 'Financeiro';

    public function __construct(private readonly GravarLancamento $gravar, private readonly Date $hoje)
    {
    }

    /**
     * Tira da conta e põe na aplicação.
     *
     * @param array<string, mixed> $dados
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Aplicação excluída ou de outro perfil.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function aplicar(array $dados): Lancamento
    {
        $detalhe = $this->conferirAplicacao($dados);
        $valor = $dados['valor_centavos'];

        return $this->criar(TipoLancamento::Aporte, $dados, [
            ['conta_id' => $dados['conta_id'], 'valor_centavos' => -$valor],
            ['conta_id' => $detalhe['investimento']->conta_id, 'valor_centavos' => $valor],
        ]);
    }

    /**
     * Tira da aplicação e põe na conta, menos o imposto retido.
     *
     * @param array<string, mixed> $dados
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Aplicação excluída ou de outro perfil.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function resgatar(array $dados): Lancamento
    {
        $detalhe = $this->conferirAplicacao($dados);
        $valor = $dados['valor_centavos'];
        $imposto = $dados['imposto_centavos'] ?? 0;
        if ($imposto >= $valor) {
            throw new LancamentoRecusadoException('O imposto precisa ser menor que o valor do resgate.');
        }
        $saldo = $this->saldoDesde($detalhe['registros'], $dados['data'], PHP_INT_MAX);
        if ($valor > $saldo) {
            throw new LancamentoRecusadoException(sprintf(
                'Maior que o saldo: %s nesta aplicação. Se o banco mostra mais, atualize o saldo antes.',
                Formatador::formatarMoeda(max(0, $saldo)),
            ));
        }
        $linhas = [
            ['conta_id' => $detalhe['investimento']->conta_id, 'valor_centavos' => -$valor],
            ['conta_id' => $dados['conta_id'], 'valor_centavos' => $valor - $imposto],
        ];
        if ($imposto === 0) {
            return $this->criar(TipoLancamento::Resgate, $dados, $linhas);
        }

        /** @var \Financeiro\Model\Table\CategoriasTable $categorias */
        $categorias = $this->fetchTable('Financeiro.Categorias');

        // A categoria, se faltar, nasce na transação do lançamento: recusado, ela não fica.
        return $categorias->getConnection()->transactional(fn(): Lancamento => $this->criar(TipoLancamento::Resgate, $dados, [
            ...$linhas,
            [
                'categoria_id' => $categorias->principalComNome('gasto', self::CATEGORIA_DO_IMPOSTO),
                'valor_centavos' => $imposto,
                'competencia' => $dados['data']->firstOfMonth(),
            ],
        ]));
    }

    /**
     * Exclui uma aplicação ou um resgate; a GravarLancamento guarda o histórico para o Desfazer.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function excluir(int $id, int $versao): Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->get($id);
        $this->conferirExclusao($lancamento);

        return $this->gravar->excluir($id, $versao);
    }

    /**
     * Recusa tirar uma aplicação ou um resgate de que o saldo de depois depende. Lançamento de
     * outro tipo passa.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function conferirExclusao(Lancamento $lancamento): void
    {
        $detalhe = $this->aplicacaoDo($lancamento);
        if ($detalhe === null) {
            return;
        }
        if ($detalhe['investimento']->conta?->arquivada_em !== null) {
            throw new LancamentoRecusadoException('Reative a aplicação antes de excluir.');
        }
        // Do mais novo para o mais antigo, até chegar neste.
        $menorSaldo = null;
        foreach ($detalhe['registros'] as $registro) {
            if ($registro['lancamento_id'] === $lancamento->id) {
                if ($menorSaldo !== null && $menorSaldo - $registro['valor'] < 0 && $registro['valor'] > 0) {
                    throw new LancamentoRecusadoException('Tem um resgate depois desta aplicação: exclua o resgate antes.');
                }

                return;
            }
            if ($registro['tipo'] === TipoLancamento::Rendimento->value) {
                throw new LancamentoRecusadoException(sprintf(
                    'Já tem um saldo informado depois, em %s: exclua esse saldo na tela do investimento antes.',
                    Formatador::formatarData($registro['data']),
                ));
            }
            $menorSaldo = min($menorSaldo ?? $registro['saldo'], $registro['saldo']);
        }
    }

    /**
     * Recusa devolver uma aplicação ou um resgate excluído se o saldo já não comporta.
     * Lançamento de outro tipo passa.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function conferirRestauracao(Lancamento $lancamento): void
    {
        $detalhe = $this->aplicacaoDo($lancamento);
        if ($detalhe === null) {
            return;
        }
        if ($detalhe['investimento']->conta?->arquivada_em !== null) {
            throw new LancamentoRecusadoException('Reative a aplicação antes de desfazer.');
        }
        foreach ($detalhe['registros'] as $registro) {
            if (self::depois($registro, $lancamento->data, $lancamento->id) && $registro['tipo'] === TipoLancamento::Rendimento->value) {
                throw new LancamentoRecusadoException('Já tem um saldo informado depois: não dá mais para desfazer.');
            }
        }
        if (
            $lancamento->tipo === TipoLancamento::Resgate->value
            && $lancamento->valor_total_centavos > $this->saldoDesde($detalhe['registros'], $lancamento->data, $lancamento->id)
        ) {
            throw new LancamentoRecusadoException('O saldo da aplicação já não cobre este resgate: não dá mais para desfazer.');
        }
    }

    /**
     * A aplicação escolhida, se estiver ativa e a data não for de antes do último saldo informado.
     *
     * @param array<string, mixed> $dados
     * @return array<string, mixed> ListaDeInvestimentos::detalhe()
     */
    private function conferirAplicacao(array $dados): array
    {
        $detalhe = (new ListaDeInvestimentos())->detalhe($dados['investimento_id'], $this->hoje);
        if ($detalhe['investimento']->conta?->arquivada_em !== null) {
            throw new LancamentoRecusadoException('Reative a aplicação antes de aplicar ou resgatar.');
        }
        foreach ($detalhe['registros'] as $registro) {
            if ($registro['tipo'] === TipoLancamento::Rendimento->value) {
                if ($dados['data']->lessThan($registro['data'])) {
                    throw new LancamentoRecusadoException(sprintf(
                        'Já tem um saldo informado em %s: use essa data ou uma depois.',
                        Formatador::formatarData($registro['data']),
                    ));
                }
                break;
            }
        }

        return $detalhe;
    }

    /**
     * O menor saldo de um ponto em diante: até ele dá para tirar sem deixar a aplicação
     * negativa. O ponto é a data e, no mesmo dia, o id (o maior possível: o fim do dia).
     *
     * @param list<array<string, mixed>> $registros Do mais novo para o mais antigo.
     */
    private function saldoDesde(array $registros, Date $data, int $id): int
    {
        $depois = [];
        foreach ($registros as $registro) {
            if (!self::depois($registro, $data, $id)) {
                return min([$registro['saldo'], ...$depois]);
            }
            $depois[] = $registro['saldo'];
        }

        return 0;
    }

    /**
     * Se o registro vem depois da data e, no mesmo dia, do id: a ordem dos registros.
     *
     * @param array<string, mixed> $registro
     */
    private static function depois(array $registro, Date $data, int $id): bool
    {
        return [$registro['data']->format('Y-m-d'), $registro['lancamento_id']] > [$data->format('Y-m-d'), $id];
    }

    /**
     * Os números da aplicação de um aporte ou resgate. Vazio se o lançamento é de outro tipo ou
     * se a aplicação foi excluída (o Desfazer dela devolve os registros).
     *
     * @return array<string, mixed>|null
     */
    private function aplicacaoDo(Lancamento $lancamento): ?array
    {
        if (!in_array($lancamento->tipo, [TipoLancamento::Aporte->value, TipoLancamento::Resgate->value], true)) {
            return null;
        }
        $contas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->select(['conta_id'])
            ->where(['lancamento_id' => $lancamento->id, 'conta_id IS NOT' => null]);
        $investimento = $this->fetchTable('Financeiro.Investimentos')->find('naoExcluidos')
            ->where(['Investimentos.conta_id IN' => $contas])
            ->first();

        return $investimento === null ? null : (new ListaDeInvestimentos())->detalhe((int)$investimento->get('id'), $this->hoje);
    }

    /**
     * @param array<string, mixed> $dados
     * @param list<array<string, mixed>> $linhas
     */
    private function criar(TipoLancamento $tipo, array $dados, array $linhas): Lancamento
    {
        return $this->gravar->criar([
            'chave_envio' => $dados['chave_envio'],
            'tipo' => $tipo->value,
            'data' => $dados['data'],
            'descricao' => $dados['descricao'],
            'valor_total_centavos' => $dados['valor_centavos'],
            'linhas' => $linhas,
        ]);
    }
}
