<?php
declare(strict_types=1);

namespace Financeiro\Service;

use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Cartao;

/**
 * As faturas de um cartão do perfil aberto (HU-16).
 *
 * O total de uma fatura é o que as compras puseram nela: as linhas do cartão com a fatura, de
 * lançamentos não excluídos, fora os pagamentos.
 */
final class FaturasDoCartao
{
    use LocatorAwareTrait;

    /**
     * "Como ficam as faturas" no Lançar: para cada parcela, a fatura em que ela cai, quanto a
     * fatura tem hoje e quanto passa a ter. Vazio se o cartão não é do perfil aberto.
     *
     * @return array{faturas: list<array{mes: \Cake\I18n\Date, vence_em: \Cake\I18n\Date, atual: int, depois: int}>}|null
     */
    public function previa(int $cartaoId, Date $data, int $valorCentavos, int $parcelas): ?array
    {
        /** @var \Financeiro\Model\Entity\Cartao|null $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->find()->where(['Cartoes.id' => $cartaoId])->first();
        if ($cartao === null) {
            return null;
        }
        $ciclo = new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento);
        $meses = $ciclo->faturasDasParcelas($data, $parcelas);
        $totais = $this->totais($cartao, $meses);
        $faturas = [];
        foreach (Dinheiro::dividir($valorCentavos, $parcelas) as $indice => $parcela) {
            $mes = $meses[$indice];
            $atual = $totais[$mes->format('Y-m-d')] ?? 0;
            $faturas[] = [
                'mes' => $mes,
                'vence_em' => $ciclo->vencimento($mes),
                'atual' => $atual,
                'depois' => $atual + $parcela,
            ];
        }

        return ['faturas' => $faturas];
    }

    /**
     * O total das compras em cada fatura do cartão nos meses dados.
     *
     * @param array<\Cake\I18n\Date> $meses
     * @return array<string, int> "AAAA-MM-01" => centavos.
     */
    private function totais(Cartao $cartao, array $meses): array
    {
        $query = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo !=' => TipoLancamento::PagamentoFatura->value,
            ]))
            ->innerJoinWith('Faturas', fn(SelectQuery $faturas) => $faturas->where([
                'Faturas.cartao_id' => $cartao->id,
                'Faturas.mes IN' => $meses,
            ]))
            ->where(['LinhasLancamento.conta_id' => $cartao->conta_id]);
        $linhas = $query
            ->select(['mes' => 'Faturas.mes', 'soma' => $query->func()->sum('LinhasLancamento.valor_centavos')])
            ->groupBy(['Faturas.mes'])
            ->disableHydration()
            ->all();
        $totais = [];
        foreach ($linhas as $linha) {
            $mes = $linha['mes'] instanceof Date ? $linha['mes']->format('Y-m-d') : (string)$linha['mes'];
            $totais[$mes] = -(int)$linha['soma'];
        }

        return $totais;
    }
}
