<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\PerfilAberto;

/**
 * A posição de 31/12/2026 do perfil aberto (HU-14), lida dos lançamentos da Abertura:
 * o saldo de cada conta (passo 1), o dinheiro de cada pessoa guardado em cada conta (passo 2),
 * o patrimônio inicial (o que é meu: contas menos o que é de terceiros) e o passo atual.
 */
final class PosicaoDeAbertura
{
    use LocatorAwareTrait;

    /**
     * @return array{
     *     saldos: array<int, int>,
     *     terceiros: array<int, array<int, int>>,
     *     lancamentos: array{saldos: array<int, \Financeiro\Model\Entity\Lancamento>, terceiros: array<int, array<int, \Financeiro\Model\Entity\Lancamento>>},
     *     totalContas: int,
     *     totalTerceiros: int,
     *     patrimonio: int,
     *     passo: int
     * }
     */
    public function ler(): array
    {
        $patrimonio = $this->fetchTable('Financeiro.Contas')->find()
            ->where(['Contas.tipo' => TipoConta::PatrimonioInicial->value])
            ->all()
            ->extract('id')
            ->toList();
        $lancamentos = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where(['Lancamentos.tipo' => TipoLancamento::Abertura->value, 'Lancamentos.deleted_at IS' => null])
            ->orderBy(['Lancamentos.id' => 'ASC'])
            ->all();

        $saldos = [];
        $terceiros = [];
        $porConta = [];
        $porPessoa = [];
        foreach ($lancamentos as $lancamento) {
            $guardada = null;
            $conta = null;
            foreach ($lancamento->linhas as $linha) {
                if ($linha->guardado_em_conta_id !== null) {
                    $guardada = $linha;
                } elseif ($linha->conta_id !== null && !in_array($linha->conta_id, $patrimonio, true)) {
                    $conta = $linha;
                }
            }
            if ($guardada !== null) {
                $terceiros[$guardada->conta_id][$guardada->guardado_em_conta_id] = -$guardada->valor_centavos;
                $porPessoa[$guardada->conta_id][$guardada->guardado_em_conta_id] = $lancamento;
            } elseif ($conta !== null) {
                $saldos[$conta->conta_id] = $conta->valor_centavos;
                $porConta[$conta->conta_id] = $lancamento;
            }
        }

        $totalContas = array_sum($saldos);
        $totalTerceiros = array_sum(array_map('array_sum', $terceiros));

        return [
            'saldos' => $saldos,
            'terceiros' => $terceiros,
            'lancamentos' => ['saldos' => $porConta, 'terceiros' => $porPessoa],
            'totalContas' => $totalContas,
            'totalTerceiros' => $totalTerceiros,
            'patrimonio' => $totalContas - $totalTerceiros,
            'passo' => (int)$this->fetchTable('Financeiro.Perfis')->get(PerfilAberto::id())->get('abertura_passo'),
        ];
    }
}
