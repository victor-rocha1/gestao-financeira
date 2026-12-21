<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Os limites do orçamento do perfil aberto (HU-27). Um limite vale do mês em que começa até o
 * mês anterior ao próximo registro da categoria: mudar não altera os meses que já passaram.
 */
final class LimitesDoOrcamento
{
    use LocatorAwareTrait;

    /**
     * O limite de cada categoria no mês. Quem está sem limite não aparece.
     *
     * @return array<int, int> Categoria => centavos.
     */
    public function doMes(Date $mes): array
    {
        $registros = $this->fetchTable('Financeiro.Orcamentos')->find()
            ->where(['Orcamentos.a_partir_de <=' => $mes])
            ->orderBy(['Orcamentos.a_partir_de' => 'ASC'])
            ->all();
        $limites = [];
        foreach ($registros as $registro) {
            $limites[$registro->get('categoria_id')] = $registro->get('limite_centavos');
        }

        return array_filter($limites, fn(?int $limite): bool => $limite !== null);
    }

    /**
     * As mudanças já marcadas de uma categoria para os meses seguintes, em ordem.
     *
     * @return list<array{mes: \Cake\I18n\Date, limite: int|null}>
     */
    public function mudancasDepoisDe(int $categoriaId, Date $mes): array
    {
        return $this->fetchTable('Financeiro.Orcamentos')->find()
            ->where(['Orcamentos.categoria_id' => $categoriaId, 'Orcamentos.a_partir_de >' => $mes])
            ->orderBy(['Orcamentos.a_partir_de' => 'ASC'])
            ->all()
            ->map(fn($registro): array => ['mes' => $registro->get('a_partir_de'), 'limite' => $registro->get('limite_centavos')])
            ->toList();
    }
}
