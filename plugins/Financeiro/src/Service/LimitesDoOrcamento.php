<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoRecorrencia;

/**
 * Os limites do orçamento do perfil aberto (HU-27). Um limite vale do mês em que começa até o
 * mês anterior ao próximo registro da categoria: mudar não altera os meses que já passaram.
 * Só para o que varia: a categoria de uma conta fixa ou assinatura em vigor não tem limite.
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

        return array_diff_key(array_filter($limites, fn(?int $limite): bool => $limite !== null), $this->semLimite($mes));
    }

    /**
     * As categorias das contas fixas e das assinaturas em vigor no mês.
     *
     * @return array<int, int> Categoria => a mesma categoria.
     */
    public function fixas(Date $mes): array
    {
        $ids = $this->fetchTable('Financeiro.Recorrencias')->find()
            ->where([
                'Recorrencias.tipo IN' => [TipoRecorrencia::ContaFixa->value, TipoRecorrencia::Assinatura->value],
                'Recorrencias.categoria_id IS NOT' => null,
                'Recorrencias.inicia_em <=' => $mes->lastOfMonth(),
                'OR' => ['Recorrencias.termina_em IS' => null, 'Recorrencias.termina_em >=' => $mes->firstOfMonth()],
            ])
            ->all()
            ->extract('categoria_id')
            ->toList();

        return array_combine($ids, $ids);
    }

    /**
     * Quem não tem limite no mês: as fixas e a principal delas, que misturaria o fixo com o que
     * varia. As outras partes dessa principal continuam podendo.
     *
     * @return array<int, int> Categoria => a mesma categoria.
     */
    public function semLimite(Date $mes): array
    {
        $fixas = $this->fixas($mes);
        if ($fixas === []) {
            return [];
        }
        $principais = $this->fetchTable('Financeiro.Categorias')->find()
            ->where(['Categorias.id IN' => $fixas, 'Categorias.categoria_pai_id IS NOT' => null])
            ->all()
            ->extract('categoria_pai_id')
            ->toList();

        return $fixas + array_combine($principais, $principais);
    }

    /**
     * Se a categoria pode ter limite no mês.
     */
    public function aceita(int $categoriaId, Date $mes): bool
    {
        /** @var \Financeiro\Model\Table\CategoriasTable $categorias */
        $categorias = $this->fetchTable('Financeiro.Categorias');

        return $categorias->aceitaLimite($categoriaId) && !isset($this->semLimite($mes)[$categoriaId]);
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
