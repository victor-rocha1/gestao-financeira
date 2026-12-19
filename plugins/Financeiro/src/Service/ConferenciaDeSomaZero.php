<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\Database\Expression\QueryExpression;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Rotina diária (HT-07): confere que cada lançamento do perfil aberto tem pelo menos duas
 * linhas e que elas somam zero. A Action GravarLancamento nunca grava o contrário; achar algum
 * quer dizer dado mexido por fora e precisa de aviso.
 */
final class ConferenciaDeSomaZero
{
    use LocatorAwareTrait;

    /**
     * Os lançamentos do perfil aberto com problema, com a soma e a quantidade de linhas.
     *
     * @return array<int, array{soma: int, linhas: int}> Lançamento => soma (centavos) e linhas.
     */
    public function lancamentosQueNaoSomamZero(): array
    {
        $lancamentos = $this->fetchTable('Financeiro.Lancamentos');
        $id = $lancamentos->aliasField('id');
        $query = $lancamentos->find();
        $soma = fn() => $query->func()->coalesce(
            [$query->func()->sum('Linhas.valor_centavos'), 0],
            ['integer', 'integer'],
        );
        $linhas = fn() => $query->func()->count('Linhas.id');
        $resultado = $query
            ->select(['id' => $id, 'soma' => $soma(), 'linhas' => $linhas()])
            ->leftJoinWith('Linhas')
            ->groupBy([$id])
            ->having(fn(QueryExpression $exp) => $exp->or(
                fn(QueryExpression $ou) => $ou->notEq($soma(), 0)->lt($linhas(), 2),
            ))
            ->orderBy([$id => 'ASC'])
            ->disableHydration()
            ->all();

        $problemas = [];
        foreach ($resultado as $linha) {
            $problemas[(int)$linha['id']] = ['soma' => (int)$linha['soma'], 'linhas' => (int)$linha['linhas']];
        }

        return $problemas;
    }
}
