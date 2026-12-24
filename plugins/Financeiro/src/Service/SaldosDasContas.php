<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\TipoConta;
use Financeiro\Model\Entity\Conta;

/**
 * Saldos da tela Contas bancárias (HU-07), no perfil aberto. Tudo vem das movimentações:
 * o saldo nunca é digitado.
 *
 * - Saldo da conta: a soma das linhas dela nos lançamentos não excluídos.
 * - Da pessoa, guardado na conta: o que as linhas das contas de pessoa marcaram como guardado
 *   ali (com o sinal trocado: a dívida com ela é negativa).
 * - Reservado: as reservas ativas na conta.
 * - Seu, sem destino: o saldo menos a parte da pessoa e o reservado.
 * - Topo: a soma dos bancos e da carteira ativos, a parte das pessoas neles e o que sobra.
 * - No banco: tudo o que há nele, o saldo da conta mais as aplicações ativas do mesmo banco. O
 *   investido fica à parte do saldo, que é o que o disponível do mês usa. Com duas contas no
 *   mesmo banco, vai na primeira; sem conta do banco, em `tudo.foraDasContas`.
 * - O que a pessoa deve (HU-36): a parte dela nos gastos divididos, menos o que devolveu.
 */
final class SaldosDasContas
{
    use LocatorAwareTrait;

    /**
     * @return array{
     *     contas: list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int, daPessoa: int, reservado: int, seu: int, investido: int, investidoDaPessoa: int, noBanco: int}>,
     *     tudo: array{total: int, investido: int, daPessoa: int, foraDasContas: int},
     *     total: int,
     *     daPessoa: int,
     *     seu: int,
     *     reservas: list<array{reserva: \Financeiro\Model\Entity\Reserva, conta: \Financeiro\Model\Entity\Conta}>,
     *     pessoas: list<array{conta: \Financeiro\Model\Entity\Conta, guardado: list<array{conta: \Financeiro\Model\Entity\Conta, valor: int}>, total: int, deve: int}>,
     *     arquivadas: list<\Financeiro\Model\Entity\Conta>
     * }
     */
    public function resumo(): array
    {
        /** @var array<int, \Financeiro\Model\Entity\Conta> $todas */
        $todas = $this->fetchTable('Financeiro.Contas')->find()->orderBy(['Contas.id' => 'ASC'])->all()->indexBy('id')->toArray();
        $saldos = $this->saldos();
        $guardado = $this->guardado();
        $devem = $this->devem();
        /** @var list<\Financeiro\Model\Entity\Reserva> $reservas */
        $reservas = $this->fetchTable('Financeiro.Reservas')->find()
            ->where(['Reservas.encerrada_em IS' => null])
            ->orderBy(['Reservas.id' => 'ASC'])
            ->all()
            ->toList();

        $reservado = [];
        foreach ($reservas as $reserva) {
            $reservado[$reserva->conta_id] = ($reservado[$reserva->conta_id] ?? 0) + $reserva->valor_centavos;
        }
        $daPessoaNaConta = [];
        foreach ($guardado as $porConta) {
            foreach ($porConta as $conta => $valor) {
                $daPessoaNaConta[$conta] = ($daPessoaNaConta[$conta] ?? 0) + $valor;
            }
        }

        // As aplicações ativas, por banco: o total e a parte das pessoas.
        $aplicado = [];
        foreach ($todas as $conta) {
            if ($conta->tipo === TipoConta::Investimento->value && $conta->arquivada_em === null) {
                $banco = (string)$conta->banco;
                $aplicado[$banco]['total'] = ($aplicado[$banco]['total'] ?? 0) + ($saldos[$conta->id] ?? 0);
                $aplicado[$banco]['daPessoa'] = ($aplicado[$banco]['daPessoa'] ?? 0) + ($daPessoaNaConta[$conta->id] ?? 0);
            }
        }
        $totalAplicado = array_sum(array_column($aplicado, 'total'));
        $aplicadoDaPessoa = array_sum(array_column($aplicado, 'daPessoa'));

        $contas = [];
        foreach ($this->comSaldo($todas) as $conta) {
            $saldo = $saldos[$conta->id] ?? 0;
            $daPessoa = $daPessoaNaConta[$conta->id] ?? 0;
            $reservadoNela = $reservado[$conta->id] ?? 0;
            $noBanco = ['total' => 0, 'daPessoa' => 0];
            if ($conta->tipo === TipoConta::Banco->value && $conta->banco !== null && isset($aplicado[$conta->banco])) {
                $noBanco = $aplicado[$conta->banco];
                unset($aplicado[$conta->banco]);
            }
            $contas[] = [
                'conta' => $conta,
                'saldo' => $saldo,
                'daPessoa' => $daPessoa,
                'reservado' => $reservadoNela,
                'seu' => $saldo - $daPessoa - $reservadoNela,
                'investido' => $noBanco['total'] - $noBanco['daPessoa'],
                'investidoDaPessoa' => $noBanco['daPessoa'],
                'noBanco' => $saldo + $noBanco['total'],
            ];
        }
        $total = array_sum(array_column($contas, 'saldo'));
        $daPessoa = array_sum(array_column($contas, 'daPessoa'));

        $pessoas = [];
        foreach ($todas as $conta) {
            if ($conta->tipo !== TipoConta::Pessoa->value || $conta->arquivada_em !== null) {
                continue;
            }
            $onde = [];
            foreach ($guardado[$conta->id] ?? [] as $id => $valor) {
                if ($valor !== 0 && isset($todas[$id])) {
                    $onde[] = ['conta' => $todas[$id], 'valor' => $valor];
                }
            }
            $pessoas[] = [
                'conta' => $conta,
                'guardado' => $onde,
                'total' => array_sum(array_column($onde, 'valor')),
                'deve' => $devem[$conta->id] ?? 0,
            ];
        }

        return [
            'contas' => $contas,
            'tudo' => [
                'total' => $total + $totalAplicado,
                'investido' => $totalAplicado - $aplicadoDaPessoa,
                'daPessoa' => $daPessoa + $aplicadoDaPessoa,
                'foraDasContas' => array_sum(array_column($aplicado, 'total')),
            ],
            'total' => $total,
            'daPessoa' => $daPessoa,
            'seu' => $total - $daPessoa,
            'reservas' => array_values(array_filter(array_map(
                fn($reserva): ?array => isset($todas[$reserva->conta_id])
                    ? ['reserva' => $reserva, 'conta' => $todas[$reserva->conta_id]]
                    : null,
                $reservas,
            ))),
            'pessoas' => $pessoas,
            'arquivadas' => array_values(array_filter(
                $todas,
                // Só as que a tela cadastra: cartão e investimento têm as deles.
                fn(Conta $conta): bool => $conta->arquivada_em !== null
                    && in_array(TipoConta::tryFrom($conta->tipo), TipoConta::cadastraveis(), true),
            )),
        ];
    }

    /**
     * Saldo de uma conta do perfil aberto, em centavos.
     */
    public function saldoDe(int $contaId): int
    {
        return $this->saldos()[$contaId] ?? 0;
    }

    /**
     * Quanto dá para retirar de uma conta (HU-10): o dinheiro da pessoa guardado nela ou, sem
     * pessoa, o saldo menos a parte das pessoas (as reservas ainda são suas).
     */
    public function disponivel(int $contaId, ?int $pessoaId): int
    {
        $guardado = $this->guardado();
        if ($pessoaId !== null) {
            return $guardado[$pessoaId][$contaId] ?? 0;
        }
        $dasPessoas = 0;
        foreach ($guardado as $porConta) {
            $dasPessoas += $porConta[$contaId] ?? 0;
        }

        return $this->saldoDe($contaId) - $dasPessoas;
    }

    /**
     * Se tirar (ou devolver, no Desfazer) o lançamento deixa negativo o dinheiro que uma pessoa
     * tem guardado em alguma conta: ela já usou o que ele tinha posto lá (HU-25).
     *
     * @param bool $devolver Devolver um lançamento excluído, em vez de tirar.
     */
    public function faltariaDaPessoa(int $lancamentoId, bool $devolver): bool
    {
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->where(['LinhasLancamento.lancamento_id' => $lancamentoId, 'LinhasLancamento.guardado_em_conta_id IS NOT' => null])
            ->all();
        $guardado = $this->guardado();
        foreach ($linhas as $linha) {
            $mudanca = ($devolver ? -1 : 1) * $linha->get('valor_centavos');
            if ($mudanca < 0 && ($guardado[$linha->get('conta_id')][$linha->get('guardado_em_conta_id')] ?? 0) + $mudanca < 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bancos antes da carteira, cada grupo na ordem de cadastro. Arquivadas ficam de fora.
     *
     * @param array<int, \Financeiro\Model\Entity\Conta> $todas
     * @return list<\Financeiro\Model\Entity\Conta>
     */
    private function comSaldo(array $todas): array
    {
        $lista = [];
        foreach (TipoConta::comSaldo() as $tipo) {
            foreach ($todas as $conta) {
                if ($conta->tipo === $tipo->value && $conta->arquivada_em === null) {
                    $lista[] = $conta;
                }
            }
        }

        return $lista;
    }

    /**
     * Saldo de cada conta: soma das linhas dos lançamentos não excluídos.
     *
     * @return array<int, int> Conta => centavos.
     */
    private function saldos(): array
    {
        $query = $this->linhas()->where(['LinhasLancamento.conta_id IS NOT' => null]);
        $resultado = $query
            ->select(['conta_id' => 'LinhasLancamento.conta_id', 'saldo' => $query->func()->sum('LinhasLancamento.valor_centavos')])
            ->groupBy(['LinhasLancamento.conta_id'])
            ->disableHydration()
            ->all();

        $saldos = [];
        foreach ($resultado as $linha) {
            $saldos[(int)$linha['conta_id']] = (int)$linha['saldo'];
        }

        return $saldos;
    }

    /**
     * O que uma pessoa te deve (HU-36): a parte dela nos gastos divididos, menos o que ela já
     * devolveu. São as linhas da conta dela sem "guardado em"; as outras são o dinheiro dela
     * guardado com você.
     */
    public function aReceber(int $pessoaId): int
    {
        return $this->devem()[$pessoaId] ?? 0;
    }

    /**
     * O que cada pessoa te deve, pelas linhas da conta dela sem "guardado em".
     *
     * @return array<int, int> Conta da pessoa => centavos.
     */
    private function devem(): array
    {
        $query = $this->linhas()
            ->innerJoinWith('Contas', fn(SelectQuery $contas) => $contas->where(['Contas.tipo' => TipoConta::Pessoa->value]))
            ->where(['LinhasLancamento.guardado_em_conta_id IS' => null]);
        $resultado = $query
            ->select(['pessoa' => 'LinhasLancamento.conta_id', 'valor' => $query->func()->sum('LinhasLancamento.valor_centavos')])
            ->groupBy(['LinhasLancamento.conta_id'])
            ->disableHydration()
            ->all();

        $devem = [];
        foreach ($resultado as $linha) {
            $devem[(int)$linha['pessoa']] = (int)$linha['valor'];
        }

        return $devem;
    }

    /**
     * Dinheiro das pessoas guardado em cada conta: as linhas das contas de pessoa marcadas com
     * onde o dinheiro está, com o sinal trocado (a dívida com a pessoa é negativa).
     *
     * @return array<int, array<int, int>> Conta da pessoa => [conta onde está => centavos].
     */
    public function guardado(): array
    {
        $query = $this->linhas()
            ->innerJoinWith('Contas', fn(SelectQuery $contas) => $contas->where(['Contas.tipo' => TipoConta::Pessoa->value]))
            ->where(['LinhasLancamento.guardado_em_conta_id IS NOT' => null]);
        $resultado = $query
            ->select([
                'pessoa' => 'LinhasLancamento.conta_id',
                'onde' => 'LinhasLancamento.guardado_em_conta_id',
                'valor' => $query->func()->sum('LinhasLancamento.valor_centavos'),
            ])
            ->groupBy(['LinhasLancamento.conta_id', 'LinhasLancamento.guardado_em_conta_id'])
            ->disableHydration()
            ->all();

        $guardado = [];
        foreach ($resultado as $linha) {
            $guardado[(int)$linha['pessoa']][(int)$linha['onde']] = -(int)$linha['valor'];
        }

        return $guardado;
    }

    /**
     * As linhas do perfil aberto, só dos lançamentos que não foram excluídos.
     */
    private function linhas(): SelectQuery
    {
        return $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where(['Lancamentos.deleted_at IS' => null]));
    }
}
