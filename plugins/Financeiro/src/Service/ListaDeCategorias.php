<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\CorCategoria;
use Financeiro\Model\Entity\Categoria;

/**
 * Categorias da tela Categorias (HU-08), no perfil aberto: gastos com as subcategorias e as
 * entradas separadas. Objetivos, rendimentos e ajuste ficam fora (MVP 1).
 *
 * A aparência (ícone e cor) sai daqui para toda tela: a subcategoria usa a da principal.
 */
final class ListaDeCategorias
{
    use LocatorAwareTrait;

    private const GRUPOS = ['gasto', 'entrada'];

    /**
     * Categorias já lidas, pelo id: a aparência da subcategoria procura a principal aqui.
     *
     * @var array<int, \Financeiro\Model\Entity\Categoria>
     */
    private array $lidas = [];

    /**
     * @return array{
     *     gastos: list<array{categoria: \Financeiro\Model\Entity\Categoria, subcategorias: list<\Financeiro\Model\Entity\Categoria>}>,
     *     entradas: list<\Financeiro\Model\Entity\Categoria>,
     *     arquivadas: list<\Financeiro\Model\Entity\Categoria>
     * }
     */
    public function resumo(): array
    {
        /** @var list<\Financeiro\Model\Entity\Categoria> $todas */
        $todas = $this->fetchTable('Financeiro.Categorias')->find()
            ->where(['Categorias.grupo IN' => self::GRUPOS])
            ->orderBy(['Categorias.ordem' => 'ASC', 'Categorias.id' => 'ASC'])
            ->all()
            ->toList();

        $subcategorias = [];
        $principais = [];
        $arquivadasPrincipais = [];
        $arquivadasSub = [];
        foreach ($todas as $categoria) {
            $this->lidas[$categoria->id] = $categoria;
            $principal = $categoria->categoria_pai_id === null;
            if ($categoria->arquivada_em !== null) {
                $principal ? $arquivadasPrincipais[] = $categoria : $arquivadasSub[] = $categoria;
            } elseif ($principal) {
                $principais[] = $categoria;
            } else {
                $subcategorias[$categoria->categoria_pai_id][] = $categoria;
            }
        }

        $gastos = [];
        $entradas = [];
        foreach ($principais as $categoria) {
            if ($categoria->grupo === 'gasto') {
                $gastos[] = ['categoria' => $categoria, 'subcategorias' => $subcategorias[$categoria->id] ?? []];
            } else {
                $entradas[] = $categoria;
            }
        }

        return [
            'gastos' => $gastos,
            'entradas' => $entradas,
            'arquivadas' => [...$arquivadasPrincipais, ...$arquivadasSub],
        ];
    }

    /**
     * As categorias de gasto ativas para um select, agrupadas pela principal: a principal e as
     * subcategorias como "Casa: Condomínio".
     *
     * @return array<string, array<int, string>>
     */
    public function opcoesDeGasto(): array
    {
        $opcoes = [];
        foreach ($this->resumo()['gastos'] as $item) {
            $grupo = [(int)$item['categoria']->id => (string)$item['categoria']->nome];
            foreach ($item['subcategorias'] as $sub) {
                $grupo[(int)$sub->id] = $item['categoria']->nome . ': ' . $sub->nome;
            }
            $opcoes[(string)$item['categoria']->nome] = $grupo;
        }

        return $opcoes;
    }

    /**
     * Subcategorias ativas de uma principal, na ordem.
     *
     * @return list<\Financeiro\Model\Entity\Categoria>
     */
    public function subcategorias(Categoria $principal): array
    {
        /** @var list<\Financeiro\Model\Entity\Categoria> */
        return $this->fetchTable('Financeiro.Categorias')->find()
            ->where(['Categorias.categoria_pai_id' => $principal->id, 'Categorias.arquivada_em IS' => null])
            ->orderBy(['Categorias.ordem' => 'ASC', 'Categorias.id' => 'ASC'])
            ->all()
            ->toList();
    }

    /**
     * Ícone e cor da categoria; na subcategoria, os da principal. Sem cor válida, cinza.
     *
     * @return array{icone: string|null, cor: string}
     */
    public function aparencia(Categoria $categoria): array
    {
        $origem = $categoria;
        if ($categoria->categoria_pai_id !== null) {
            $origem = $this->lidas[$categoria->categoria_pai_id]
                ??= $this->fetchTable('Financeiro.Categorias')->get($categoria->categoria_pai_id);
        }

        return [
            'icone' => $origem->icone,
            'cor' => (CorCategoria::tryFrom((string)$origem->cor) ?? CorCategoria::Cinza)->value,
        ];
    }
}
