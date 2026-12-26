<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\DefinirLimite;
use Financeiro\Action\GravarLancamento;
use Financeiro\Service\ListaDeMovimentacoes;

/**
 * O mês (?mes=AAAA-MM) ou o ano (?ano=AAAA) que a tela mostra, em Relatórios e Investimentos. Sem
 * eles, ou fora da lista, o de hoje. A tela usa o elemento Financeiro.navegacao/abas_periodo.
 */
trait EscolhaDePeriodo
{
    /**
     * @return array{mes: \Cake\I18n\Date, meses: array<string, string>}
     */
    protected function mesEscolhido(Date $hoje): array
    {
        $padrao = DefinirLimite::primeiroMes($hoje);
        $meses = array_filter(ListaDeMovimentacoes::periodos($hoje), fn(string $valor): bool => str_contains($valor, '-'), ARRAY_FILTER_USE_KEY);
        // Antes de o sistema começar, só o primeiro mês dele.
        $meses += [$padrao->format('Y-m') => Formatador::formatarMes($padrao->year, $padrao->month)];
        $pedido = $this->request->getQuery('mes');
        $mes = is_string($pedido) && isset($meses[$pedido]) ? $pedido : $padrao->format('Y-m');

        return ['mes' => new Date("$mes-01"), 'meses' => $meses];
    }

    /**
     * `mes` é o da aba do mês: o de hoje ou, num ano que passou, dezembro dele.
     *
     * @return array{ano: int, anos: array<string, string>, mes: \Cake\I18n\Date}
     */
    protected function anoEscolhido(Date $hoje): array
    {
        $padrao = DefinirLimite::primeiroMes($hoje);
        // Do ano em que o sistema começa até o de hoje, para os anos que passaram continuarem abertos.
        $primeiro = (new Date(GravarLancamento::INICIO))->year;
        $anos = range($primeiro, max($primeiro, $hoje->year));
        $pedido = $this->request->getQuery('ano');
        $ano = is_string($pedido) && ctype_digit($pedido) && in_array((int)$pedido, $anos, true) ? (int)$pedido : $padrao->year;

        return [
            'ano' => $ano,
            'anos' => array_combine(array_map('strval', $anos), array_map(fn(int $um): string => "Ano de $um", $anos)),
            'mes' => $ano === $padrao->year ? $padrao : new Date("$ano-12-01"),
        ];
    }
}
