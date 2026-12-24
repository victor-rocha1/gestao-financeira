<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * O gasto de cada categoria principal, mês a mês, no perfil aberto (HU-28; os relatórios
 * reusam). Conta pela competência (a parcela no mês dela, D1), só as linhas de categoria de
 * gasto, sem lançamento excluído e sem competência depois de hoje. A subcategoria soma na
 * principal, menos quando se pede cada uma (`cadaUma`), para o limite dela. É a mesma regra das despesas de Movimentações.
 */
final class GastosPorCategoria
{
    use LocatorAwareTrait;

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @return array<int, array<string, int>> Principal (ou cada categoria) => "AAAA-MM" => centavos. Sem gasto, fora.
     */
    public function porMes(Date $inicio, Date $fim, bool $cadaUma = false): array
    {
        $principalDe = [];
        foreach ($this->fetchTable('Financeiro.Categorias')->find()->where(['Categorias.grupo' => 'gasto'])->all() as $categoria) {
            $principalDe[$categoria->id] = $cadaUma ? $categoria->id : ($categoria->categoria_pai_id ?? $categoria->id);
        }
        if ($principalDe === []) {
            return [];
        }
        $ate = $fim->greaterThan($this->hoje) ? $this->hoje : $fim;

        $query = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where(['Lancamentos.deleted_at IS' => null]))
            ->where([
                'LinhasLancamento.categoria_id IN' => array_keys($principalDe),
                'LinhasLancamento.competencia >=' => $inicio->firstOfMonth(),
                'LinhasLancamento.competencia <=' => $ate,
            ]);
        $linhas = $query
            ->select([
                'categoria' => 'LinhasLancamento.categoria_id',
                'competencia' => 'LinhasLancamento.competencia',
                'soma' => $query->func()->sum('LinhasLancamento.valor_centavos'),
            ])
            ->groupBy(['LinhasLancamento.categoria_id', 'LinhasLancamento.competencia'])
            ->orderBy(['LinhasLancamento.competencia' => 'ASC'])
            ->disableHydration()
            ->all();

        $gastos = [];
        foreach ($linhas as $linha) {
            $principal = $principalDe[(int)$linha['categoria']];
            /** @var \Cake\I18n\Date $competencia */
            $competencia = $linha['competencia'];
            $mes = $competencia->format('Y-m');
            $gastos[$principal][$mes] = ($gastos[$principal][$mes] ?? 0) + (int)$linha['soma'];
        }

        return array_filter(array_map(fn(array $meses): array => array_filter($meses), $gastos));
    }
}
