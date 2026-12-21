<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * As aplicações do perfil aberto (HU-21), com o saldo de cada uma (a soma dos registros da
 * conta, pelo SaldosDasContas). As excluídas ficam de fora.
 */
final class ListaDeInvestimentos
{
    use LocatorAwareTrait;

    /**
     * As ativas, na ordem de cadastro.
     *
     * @return list<array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int}>
     */
    public function ativos(): array
    {
        return $this->listar(false);
    }

    /**
     * As arquivadas, na ordem de cadastro.
     *
     * @return list<array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int}>
     */
    public function arquivados(): array
    {
        return $this->listar(true);
    }

    /**
     * @return list<array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int}>
     */
    private function listar(bool $arquivados): array
    {
        $saldos = new SaldosDasContas();
        /** @var list<\Financeiro\Model\Entity\Investimento> $investimentos */
        $investimentos = $this->fetchTable('Financeiro.Investimentos')->find('naoExcluidos')
            ->contain(['Contas', 'Objetivos'])
            ->where(['Contas.arquivada_em IS' . ($arquivados ? ' NOT' : '') => null])
            ->orderBy(['Investimentos.id' => 'ASC'])
            ->all()
            ->toList();

        return array_map(fn($investimento): array => [
            'investimento' => $investimento,
            'saldo' => $saldos->saldoDe($investimento->conta_id),
        ], $investimentos);
    }
}
