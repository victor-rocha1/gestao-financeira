<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoLancamento;

/**
 * O mês no Início da empresa (HU-33 F4; Figma: Co-vr-ini-cio): o que entrou, os gastos, o que o
 * sócio retirou e o que ficou (entrou − gastos − retirou), e as categorias que mais gastaram. A
 * retirada não é gasto: aparece à parte. O aporte não é entrada.
 */
final class ResumoDoMes
{
    use LocatorAwareTrait;

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @return array{mes: \Cake\I18n\Date, vazio: bool, entrou: int, gastos: int, retirou: int, ficou: int, categorias: list<array{nome: string, valor: int}>}
     */
    public function ler(): array
    {
        $mes = $this->hoje->firstOfMonth();
        $relatorio = (new Relatorio($this->hoje))->doMes($mes);
        $lancamentos = $this->fetchTable('Financeiro.Lancamentos');
        $retirou = (int)$lancamentos->find()
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::RetiradaSocio->value,
                'Lancamentos.data >=' => $mes,
                'Lancamentos.data <=' => $mes->lastOfMonth(),
            ])
            ->select(['total' => $lancamentos->find()->func()->sum('Lancamentos.valor_total_centavos')])
            ->disableHydration()
            ->first()['total'];
        $categorias = [];
        foreach ($relatorio['categorias'] as $item) {
            if ($item['valor'] > 0) {
                $categorias[] = ['nome' => (string)$item['categoria']->nome, 'valor' => $item['valor']];
            }
        }

        return [
            'mes' => $mes,
            'vazio' => $relatorio['vazio'] && $retirou === 0,
            'entrou' => $relatorio['receitas'],
            'gastos' => $relatorio['despesas'],
            'retirou' => $retirou,
            'ficou' => $relatorio['receitas'] - $relatorio['despesas'] - $retirou,
            'categorias' => array_slice($categorias, 0, 3),
        ];
    }
}
