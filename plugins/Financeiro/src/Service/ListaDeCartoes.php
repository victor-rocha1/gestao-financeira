<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\TipoConta;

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

    /**
     * O crédito ainda a pagar em cada banco: a fatura aberta, as fechadas e as próximas. O cartão
     * fica na conta do mesmo banco (de preferência a que paga a fatura) ou, sem nenhuma, na que paga.
     *
     * @param array<\Financeiro\Model\Entity\Conta> $contas As contas bancárias da tela.
     * @return array<int, list<array{cartao: \Financeiro\Model\Entity\Cartao, total: int, fechadas: int, aberta: int, proximas: int}>> Conta => cartões.
     */
    public function aPagarPorConta(array $contas, Date $hoje): array
    {
        $faturas = new FaturasDoCartao();
        $lista = [];
        foreach ($this->ativos() as $cartao) {
            $banco = $cartao->conta?->banco;
            $doBanco = [];
            foreach ($contas as $conta) {
                if ($banco !== null && $conta->tipo === TipoConta::Banco->value && $conta->banco === $banco) {
                    $doBanco[] = $conta->id;
                }
            }
            $contaId = $doBanco === [] || in_array($cartao->conta_pagamento_id, $doBanco, true) ? $cartao->conta_pagamento_id : $doBanco[0];
            if ($contaId === null) {
                continue;
            }
            $partes = array_intersect_key($faturas->limite($cartao, $hoje), ['fechadas' => 0, 'aberta' => 0, 'proximas' => 0]);
            $lista[$contaId][] = ['cartao' => $cartao, 'total' => array_sum($partes)] + $partes;
        }

        return $lista;
    }

    private function consulta(): SelectQuery
    {
        return $this->fetchTable('Financeiro.Cartoes')->find()
            ->contain(['Contas', 'ContaPagamento'])
            ->orderBy(['Cartoes.id' => 'ASC']);
    }
}
