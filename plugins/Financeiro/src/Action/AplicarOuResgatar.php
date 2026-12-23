<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Investimento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ListaDeInvestimentos;
use Financeiro\Service\SaldosDasContas;

/**
 * Aplicar e resgatar (HU-24): o dinheiro vai de um banco ou da carteira para a aplicação e
 * volta. Nenhum dos dois é gasto nem receita. Grava pela GravarLancamento (tudo ou nada, envio
 * repetido recusado).
 *
 * Duas regras protegem o saldo da aplicação: ele nunca fica negativo, e nada muda antes de um
 * saldo informado (HU-23), que já contou com tudo o que veio antes dele. Valem também ao
 * excluir e ao desfazer.
 *
 * Quando parte da aplicação é de outra pessoa (HU-25), a parte dela no valor vai junto: sai do
 * dinheiro dela guardado na conta e fica guardado na aplicação, ou o contrário.
 *
 * Campos: `valor_centavos`, `data` (Date), `descricao`, `conta_id`, `investimento_id` e
 * `chave_envio`.
 */
final class AplicarOuResgatar
{
    use LocatorAwareTrait;

    /**
     * A recusa quando o dinheiro da pessoa que tem parte na aplicação ficaria negativo (HU-25).
     */
    public const DELA_JA_USADO = 'O dinheiro dela já foi usado depois disto: exclua antes a retirada ou o resgate dela.';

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
        $dela = $this->parteDela($detalhe, $valor);
        if ($dela !== 0) {
            $guardado = (new SaldosDasContas())->disponivel($dados['conta_id'], $detalhe['investimento']->pessoa_conta_id);
            if ($dela > $guardado) {
                throw new LancamentoRecusadoException(sprintf(
                    'A parte dela nesta aplicação é %s (%d%%), e ela tem %s em %s. Lance o dinheiro dela em Movimentar conta antes.',
                    Formatador::formatarMoeda($dela),
                    $detalhe['investimento']->parte_pessoa,
                    Formatador::formatarMoeda(max(0, $guardado)),
                    $this->fetchTable('Financeiro.Contas')->get($dados['conta_id'])->get('nome'),
                ));
            }
        }

        return $this->criar(TipoLancamento::Aporte, $dados, $detalhe['investimento'], $valor, $dela);
    }

    /**
     * Tira da aplicação e põe na conta.
     *
     * @param array<string, mixed> $dados
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Aplicação excluída ou de outro perfil.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function resgatar(array $dados): Lancamento
    {
        $detalhe = $this->conferirAplicacao($dados);
        $valor = $dados['valor_centavos'];
        $saldo = $this->saldoDesde($detalhe['registros'], $dados['data'], PHP_INT_MAX);
        if ($valor > $saldo) {
            throw new LancamentoRecusadoException(sprintf(
                'Maior que o saldo: %s nesta aplicação. Se o banco mostra mais, atualize o saldo antes.',
                Formatador::formatarMoeda(max(0, $saldo)),
            ));
        }

        return $this->criar(TipoLancamento::Resgate, $dados, $detalhe['investimento'], -$valor, $this->parteDela($detalhe, -$valor));
    }

    /**
     * Edita uma aplicação ou um resgate (HU-36) com as regras de lançar, contando sem ele. A
     * aplicação não muda. Recusa se já tem um saldo informado depois (ele já contou com isto) ou
     * se, com o valor novo, o saldo da aplicação ou o dinheiro da pessoa ficaria negativo depois.
     *
     * @param array<string, mixed> $dados `valor_centavos`, `data`, `descricao` e `conta_id`.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function editar(int $id, int $versao, array $dados): Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->get($id);
        $detalhe = $this->paraMudar($lancamento);
        $investimento = $detalhe['investimento'];
        $dados = ['chave_envio' => null, 'investimento_id' => $investimento->id] + $dados;
        $resgate = $lancamento->tipo === TipoLancamento::Resgate->value;
        $delaAntes = $this->dela($investimento);

        return $this->gravar->substituir($id, $versao, function () use ($dados, $resgate, $investimento, $delaAntes): void {
            $resgate ? $this->resgatar($dados) : $this->aplicar($dados);
            $this->conferirDepois($investimento, $delaAntes);
        });
    }

    /**
     * Desfaz a edição de uma aplicação ou de um resgate com as mesmas conferências da edição.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function desfazerEdicao(int $id, int $versao): Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->get($id);
        $investimento = $this->paraMudar($lancamento)['investimento'];
        $delaAntes = $this->dela($investimento);

        return $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional(
            function () use ($id, $versao, $investimento, $delaAntes): Lancamento {
                $desfeito = $this->gravar->desfazerEdicao($id, $versao);
                // A data de antes também não pode ficar antes de um saldo informado.
                $this->paraMudar($desfeito);
                $this->conferirDepois($investimento, $delaAntes);

                return $desfeito;
            },
        );
    }

    /**
     * A aplicação de um aporte ou resgate que ainda muda: sem saldo informado depois dele.
     *
     * @return array<string, mixed> ListaDeInvestimentos::detalhe()
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function paraMudar(Lancamento $lancamento): array
    {
        $detalhe = $this->aplicacaoDo($lancamento);
        if ($detalhe === null) {
            throw new LancamentoRecusadoException('Esta movimentação não é uma aplicação nem um resgate.');
        }
        foreach ($detalhe['registros'] as $registro) {
            if ($registro['tipo'] === TipoLancamento::Rendimento->value && self::depois($registro, $lancamento->data, $lancamento->id)) {
                throw new LancamentoRecusadoException(sprintf(
                    'Já tem um saldo informado depois, em %s: exclua esse saldo na tela do investimento antes.',
                    Formatador::formatarData($registro['data']),
                ));
            }
        }

        return $detalhe;
    }

    /**
     * O dinheiro da pessoa que tem parte na aplicação, por conta onde está guardado.
     *
     * @return array<int, int>
     */
    private function dela(Investimento $investimento): array
    {
        return $investimento->pessoa_conta_id === null ? [] : ((new SaldosDasContas())->guardado()[$investimento->pessoa_conta_id] ?? []);
    }

    /**
     * Depois de mudar: o saldo da aplicação nunca fica negativo, e o dinheiro da pessoa não
     * fica negativo onde antes não estava.
     *
     * @param array<int, int> $delaAntes self::dela() de antes da mudança.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function conferirDepois(Investimento $investimento, array $delaAntes): void
    {
        foreach ((new ListaDeInvestimentos())->detalhe($investimento->id, $this->hoje)['registros'] as $registro) {
            if ($registro['saldo'] < 0) {
                throw new LancamentoRecusadoException('Com este valor, um resgate de depois fica maior que o saldo: mude ou exclua o resgate antes.');
            }
        }
        foreach ($this->dela($investimento) as $onde => $valor) {
            if ($valor < 0 && $valor < ($delaAntes[$onde] ?? 0)) {
                throw new LancamentoRecusadoException(self::DELA_JA_USADO);
            }
        }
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
                break;
            }
            if ($registro['tipo'] === TipoLancamento::Rendimento->value) {
                throw new LancamentoRecusadoException(sprintf(
                    'Já tem um saldo informado depois, em %s: exclua esse saldo na tela do investimento antes.',
                    Formatador::formatarData($registro['data']),
                ));
            }
            $menorSaldo = min($menorSaldo ?? $registro['saldo'], $registro['saldo']);
        }
        if ((new SaldosDasContas())->faltariaDaPessoa($lancamento->id, false)) {
            throw new LancamentoRecusadoException(self::DELA_JA_USADO);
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
        if ((new SaldosDasContas())->faltariaDaPessoa($lancamento->id, true)) {
            throw new LancamentoRecusadoException(self::DELA_JA_USADO);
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
     * Quanto da mudança no saldo da aplicação é da pessoa que tem parte nela (HU-25).
     *
     * @param array<string, mixed> $detalhe ListaDeInvestimentos::detalhe()
     */
    private function parteDela(array $detalhe, int $variacao): int
    {
        return $detalhe['investimento']->parteDaPessoa($variacao, $detalhe['saldo'], $detalhe['parte']['saldo'] ?? 0);
    }

    /**
     * @param array<string, mixed> $dados
     * @param int $variacao Quanto o saldo da aplicação muda; a conta muda o contrário.
     * @param int $dela Quanto dessa mudança é da pessoa.
     */
    private function criar(TipoLancamento $tipo, array $dados, Investimento $investimento, int $variacao, int $dela): Lancamento
    {
        $linhas = [
            ['conta_id' => $dados['conta_id'], 'valor_centavos' => -$variacao],
            ['conta_id' => $investimento->conta_id, 'valor_centavos' => $variacao],
        ];
        if ($dela !== 0) {
            $linhas[] = ['conta_id' => $investimento->pessoa_conta_id, 'valor_centavos' => $dela, 'guardado_em_conta_id' => $dados['conta_id']];
            $linhas[] = ['conta_id' => $investimento->pessoa_conta_id, 'valor_centavos' => -$dela, 'guardado_em_conta_id' => $investimento->conta_id];
        }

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
