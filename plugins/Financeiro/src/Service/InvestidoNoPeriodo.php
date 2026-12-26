<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;

/**
 * O que foi investido, mês a mês, no perfil aberto: o aplicado menos o resgatado, só a sua parte.
 * Não é despesa, mas também não sobra: sai da sobra de Movimentações e dos relatórios. O
 * rendimento e o que já estava investido na Abertura não entram.
 */
final class InvestidoNoPeriodo
{
    use LocatorAwareTrait;

    /**
     * Pela categoria do investimento; sem categoria, pelo nome da aplicação.
     *
     * @return array<string, array<string, int>> Nome => "AAAA-MM" => centavos. Negativo: resgatou mais.
     */
    public function porMes(Date $inicio, Date $fim): array
    {
        /** @var array<int, \Financeiro\Model\Entity\Conta> $contas */
        $contas = $this->fetchTable('Financeiro.Contas')->find()->where(['Contas.tipo' => TipoConta::Investimento->value])->all()->indexBy('id')->toArray();
        if ($contas === []) {
            return [];
        }
        $nomes = array_map(fn($conta): string => (string)$conta->nome, $contas);
        foreach ($this->fetchTable('Financeiro.Investimentos')->find()->contain(['Objetivos']) as $investimento) {
            if ($investimento->objetivo !== null) {
                $nomes[$investimento->conta_id] = (string)$investimento->objetivo->nome;
            }
        }
        $lancamentos = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo IN' => [TipoLancamento::Aporte->value, TipoLancamento::Resgate->value],
                'Lancamentos.data >=' => $inicio,
                'Lancamentos.data <=' => $fim,
            ])
            ->orderBy(['Lancamentos.data' => 'ASC', 'Lancamentos.id' => 'ASC'])
            ->all();
        $investido = [];
        foreach ($lancamentos as $lancamento) {
            $mes = $lancamento->data->format('Y-m');
            foreach ($lancamento->linhas as $linha) {
                $nome = $nomes[$linha->guardado_em_conta_id ?? $linha->conta_id] ?? null;
                if ($nome !== null) {
                    $investido[$nome][$mes] = ($investido[$nome][$mes] ?? 0) + (int)$linha->valor_centavos;
                }
            }
        }

        return array_filter(array_map(fn(array $meses): array => array_filter($meses), $investido));
    }

    /**
     * Quanto do lançamento é seu nas contas destes tipos. A linha da pessoa conta onde o dinheiro
     * dela fica guardado, com o sinal trocado: tira a parte dela.
     *
     * @param iterable<\Financeiro\Model\Entity\LinhaLancamento> $linhas
     * @param array<int, \Financeiro\Model\Entity\Conta> $contas
     * @param list<\Financeiro\Enum\TipoConta> $tipos
     */
    public static function parteSua(iterable $linhas, array $contas, array $tipos): int
    {
        $soma = 0;
        foreach ($linhas as $linha) {
            $tipo = $contas[$linha->guardado_em_conta_id ?? $linha->conta_id]->tipo ?? null;
            if ($tipo !== null && in_array(TipoConta::from($tipo), $tipos, true)) {
                $soma += (int)$linha->valor_centavos;
            }
        }

        return $soma;
    }
}
