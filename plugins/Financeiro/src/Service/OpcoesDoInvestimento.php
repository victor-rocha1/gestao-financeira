<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\Banco;
use Financeiro\Enum\ResgateInvestimento;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoInvestimento;
use Financeiro\Model\Entity\Investimento;

/**
 * As escolhas do cadastro de investimento (elemento campos_investimento), em Investimentos e na
 * Abertura.
 */
final class OpcoesDoInvestimento
{
    use LocatorAwareTrait;

    /**
     * @return array{bancos: array<string, string>, tipos: array<string, string>, resgates: array<string, string>, objetivos: array<int, string>, pessoas: array<int, string>, umaPessoa: bool}
     */
    public function ler(Investimento $investimento): array
    {
        $objetivos = $this->fetchTable('Financeiro.Categorias')->find('list', valueField: 'nome')
            ->where(['Categorias.grupo' => 'objetivo', 'Categorias.arquivada_em IS' => null])
            ->orderBy(['Categorias.ordem' => 'ASC', 'Categorias.id' => 'ASC'])
            ->toArray();
        // O objetivo arquivado continua no select da aplicação que já o usa: salvar não o perde.
        $atual = $investimento->objetivo;
        if ($atual !== null && !isset($objetivos[$atual->id])) {
            $objetivos[$atual->id] = $atual->nome . ' (arquivado)';
        }
        $pessoas = $this->fetchTable('Financeiro.Contas')->find('list', valueField: 'nome')
            ->where(['Contas.tipo' => TipoConta::Pessoa->value, 'Contas.arquivada_em IS' => null])
            ->orderBy(['Contas.id' => 'ASC'])
            ->toArray();
        $umaPessoa = count($pessoas) === 1;
        $dona = $investimento->pessoa;
        if ($dona !== null && !isset($pessoas[$dona->id])) {
            $pessoas[$dona->id] = $dona->nome . ' (arquivada)';
        }

        return [
            'bancos' => Banco::opcoes(),
            'tipos' => TipoInvestimento::opcoes(),
            'resgates' => ResgateInvestimento::opcoes(),
            'objetivos' => $objetivos,
            'pessoas' => $pessoas,
            'umaPessoa' => $umaPessoa,
        ];
    }
}
