<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\TipoLancamento;

/**
 * Sugestões do formulário Lançar gasto (HU-09), no perfil aberto, a partir dos gastos que não
 * foram excluídos: as subcategorias mais usadas ("Com o que foi?") e as descrições já usadas
 * em cada categoria.
 */
final class SugestoesDeGasto
{
    use LocatorAwareTrait;

    /**
     * As subcategorias de gasto ativas mais usadas, da mais para a menos usada.
     *
     * @return list<\Financeiro\Model\Entity\Categoria>
     */
    public function atalhos(int $limite = 6): array
    {
        $query = $this->linhasDeGasto();
        $usos = $query
            ->select(['categoria_id' => 'LinhasLancamento.categoria_id', 'usos' => $query->func()->count('*')])
            ->groupBy(['LinhasLancamento.categoria_id'])
            ->disableHydration()
            ->all()
            ->combine('categoria_id', 'usos')
            ->toArray();
        if ($usos === []) {
            return [];
        }

        $categorias = $this->fetchTable('Financeiro.Categorias')->find()
            ->where([
                'Categorias.id IN' => array_keys($usos),
                'Categorias.grupo' => 'gasto',
                'Categorias.categoria_pai_id IS NOT' => null,
                'Categorias.arquivada_em IS' => null,
            ])
            ->all()
            ->toList();
        usort($categorias, fn($a, $b): int => [(int)$usos[$b->id], $a->id] <=> [(int)$usos[$a->id], $b->id]);

        return array_slice($categorias, 0, $limite);
    }

    /**
     * As descrições mais usadas em cada categoria (as mais recentes desempatam).
     *
     * @return array<int, list<string>> Categoria => descrições.
     */
    public function descricoes(int $porCategoria = 4): array
    {
        $query = $this->linhasDeGasto()->where(['Lancamentos.descricao IS NOT' => null]);
        $resultado = $query
            ->select([
                'categoria_id' => 'LinhasLancamento.categoria_id',
                'descricao' => 'Lancamentos.descricao',
                'usos' => $query->func()->count('*'),
                'ultima' => $query->func()->max('Lancamentos.data'),
            ])
            ->groupBy(['LinhasLancamento.categoria_id', 'Lancamentos.descricao'])
            ->orderBy(['usos' => 'DESC', 'ultima' => 'DESC', 'descricao' => 'ASC'])
            ->disableHydration()
            ->all();

        $descricoes = [];
        foreach ($resultado as $linha) {
            $categoria = (int)$linha['categoria_id'];
            if (count($descricoes[$categoria] ?? []) < $porCategoria) {
                $descricoes[$categoria][] = (string)$linha['descricao'];
            }
        }

        return $descricoes;
    }

    /**
     * As linhas de categoria dos gastos não excluídos do perfil aberto.
     */
    private function linhasDeGasto(): SelectQuery
    {
        return $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::Gasto->value,
            ]))
            ->where(['LinhasLancamento.categoria_id IS NOT' => null]);
    }
}
