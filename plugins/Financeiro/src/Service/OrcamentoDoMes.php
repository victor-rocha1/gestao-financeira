<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\FaixaDoOrcamento;
use Financeiro\Model\Entity\Categoria;

/**
 * O orçamento de um mês no perfil aberto (HU-28): o total só das categorias com limite, cada
 * uma da mais usada para a menos, e as que gastaram sem limite, fora do total. O gasto é o do
 * GastosPorCategoria; o limite, o do LimitesDoOrcamento.
 */
final class OrcamentoDoMes
{
    use LocatorAwareTrait;

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @return array{
     *     mes: \Cake\I18n\Date,
     *     total: array{gasto: int, limite: int, resta: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}|null,
     *     itens: list<array{categoria: \Financeiro\Model\Entity\Categoria, gasto: int, limite: int, resta: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}>,
     *     semLimite: list<array{categoria: \Financeiro\Model\Entity\Categoria, gasto: int}>
     * }
     *
     * `total` é nulo quando nenhuma categoria tem limite no mês. `resta` negativo: passou.
     */
    public function ler(Date $mes): array
    {
        $mes = $mes->firstOfMonth();
        $chave = $mes->format('Y-m');
        $limites = (new LimitesDoOrcamento())->doMes($mes);
        $gastos = array_map(
            fn(array $meses): int => $meses[$chave] ?? 0,
            (new GastosPorCategoria($this->hoje))->porMes($mes, $mes->lastOfMonth()),
        );
        /** @var array<int, \Financeiro\Model\Entity\Categoria> $categorias */
        $categorias = $this->fetchTable('Financeiro.Categorias')->find()
            ->where(['Categorias.grupo' => 'gasto', 'Categorias.categoria_pai_id IS' => null])
            ->orderBy(['Categorias.ordem' => 'ASC', 'Categorias.id' => 'ASC'])
            ->all()
            ->indexBy('id')
            ->toArray();

        $itens = [];
        $semLimite = [];
        foreach ($categorias as $id => $categoria) {
            $gasto = $gastos[$id] ?? 0;
            if (isset($limites[$id]) && ($gasto > 0 || $categoria->arquivada_em === null)) {
                $itens[] = ['categoria' => $categoria] + self::uso($gasto, $limites[$id]);
            } elseif (!isset($limites[$id]) && $gasto > 0) {
                $semLimite[] = ['categoria' => $categoria, 'gasto' => $gasto];
            }
        }
        // Da mais usada para a menos, pela fração exata (a porcentagem arredondada empata).
        usort($itens, fn(array $a, array $b): int => $b['gasto'] * $a['limite'] <=> $a['gasto'] * $b['limite']);
        usort($semLimite, fn(array $a, array $b): int => $b['gasto'] <=> $a['gasto']);

        return [
            'mes' => $mes,
            'total' => $itens === [] ? null : self::uso(
                array_sum(array_column($itens, 'gasto')),
                array_sum(array_column($itens, 'limite')),
            ),
            'itens' => $itens,
            'semLimite' => $semLimite,
        ];
    }

    /**
     * @return array{gasto: int, limite: int, resta: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}
     */
    private static function uso(int $gasto, int $limite): array
    {
        // Arredonda meio para cima, sem float. Um estorno maior que o gasto do mês (HU-36) é 0%.
        $porcentagem = intdiv(200 * max(0, $gasto) + $limite, 2 * $limite);

        return [
            'gasto' => $gasto,
            'limite' => $limite,
            'resta' => $limite - $gasto,
            'porcentagem' => $porcentagem,
            'faixa' => FaixaDoOrcamento::daPorcentagem($porcentagem),
        ];
    }
}
