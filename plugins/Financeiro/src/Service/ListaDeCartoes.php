<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * Os cartões de crédito do perfil aberto (HU-15), com a conta (nome e banco) e a conta que paga
 * a fatura. Ativos e arquivados separados, na ordem do cadastro.
 */
final class ListaDeCartoes
{
    use LocatorAwareTrait;

    /**
     * @return array<\Financeiro\Model\Entity\Cartao>
     */
    public function ativos(): array
    {
        return $this->consulta()->where(['Contas.arquivada_em IS' => null])->all()->toList();
    }

    /**
     * @return array<\Financeiro\Model\Entity\Cartao>
     */
    public function arquivados(): array
    {
        return $this->consulta()->where(['Contas.arquivada_em IS NOT' => null])->all()->toList();
    }

    private function consulta(): SelectQuery
    {
        return $this->fetchTable('Financeiro.Cartoes')->find()
            ->contain(['Contas', 'ContaPagamento'])
            ->orderBy(['Cartoes.id' => 'ASC']);
    }
}
