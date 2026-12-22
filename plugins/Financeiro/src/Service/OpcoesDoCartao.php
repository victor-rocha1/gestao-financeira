<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\Banco;

/**
 * As escolhas do formulário de cartão (HU-15, e na empresa HU-33 F8): os bancos, os dias do
 * mês e as contas do perfil aberto que podem pagar a fatura (bancos e carteira ativos).
 */
final class OpcoesDoCartao
{
    use LocatorAwareTrait;

    /**
     * @return array{bancos: array<string, string>, dias: array<int, string>, contasPagamento: array<int, string>}
     */
    public function ler(): array
    {
        $bancos = [];
        foreach (Banco::cases() as $banco) {
            $bancos[$banco->value] = $banco->rotulo();
        }

        return [
            'bancos' => $bancos,
            'dias' => array_combine(range(1, 31), array_map('strval', range(1, 31))),
            'contasPagamento' => $this->fetchTable('Financeiro.Contas')->find('comSaldo')
                ->find('list', valueField: 'nome')
                ->orderBy(['Contas.id' => 'ASC'])
                ->toArray(),
        ];
    }
}
