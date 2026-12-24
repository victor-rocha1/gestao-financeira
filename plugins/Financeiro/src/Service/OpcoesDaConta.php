<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\Banco;
use Financeiro\Model\Entity\Conta;

/**
 * As escolhas do cadastro de conta (elemento campos_conta), em Contas bancárias e na Abertura.
 */
final class OpcoesDaConta
{
    use LocatorAwareTrait;

    /**
     * @param list<\Financeiro\Enum\TipoConta> $tipos Os que a tela cadastra.
     * @return array{tipos: array<string, array{rotulo: string, ajuda: string}>, bancos: array<string, string>, guardaDinheiro: array<int, string>}
     */
    public function ler(Conta $conta, array $tipos): array
    {
        $opcoes = [];
        foreach ($tipos as $tipo) {
            $opcoes[$tipo->value] = ['rotulo' => $tipo->rotulo(), 'ajuda' => $tipo->ajuda()];
        }
        // Onde o dinheiro da pessoa fica: bancos e carteira ativos, menos a própria conta.
        $guardaDinheiro = $this->fetchTable('Financeiro.Contas')->find('comSaldo')
            ->find('list', valueField: 'nome')
            ->orderBy(['Contas.id' => 'ASC']);
        if (!$conta->isNew()) {
            $guardaDinheiro->where(['Contas.id !=' => $conta->id]);
        }

        return ['tipos' => $opcoes, 'bancos' => Banco::opcoes(), 'guardaDinheiro' => $guardaDinheiro->toArray()];
    }
}
