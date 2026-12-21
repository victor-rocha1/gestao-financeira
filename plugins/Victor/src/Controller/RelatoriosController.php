<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\DefinirLimite;
use Financeiro\Action\GravarLancamento;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\Relatorio;

/**
 * Relatórios do perfil Pessoal: o mês (HU-29), com o mês em ?mes=AAAA-MM, e o ano (HU-30), com
 * o ano em ?ano=AAAA. Sem eles, ou fora da lista, o de hoje. Quem calcula é o Relatorio.
 */
class RelatoriosController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $hoje = Date::today();
        $padrao = DefinirLimite::primeiroMes($hoje);
        $meses = array_filter(ListaDeMovimentacoes::periodos($hoje), fn(string $valor): bool => str_contains($valor, '-'), ARRAY_FILTER_USE_KEY);
        // Antes de o sistema começar, só o primeiro mês dele.
        $meses += [$padrao->format('Y-m') => Formatador::formatarMes($padrao->year, $padrao->month)];
        $pedido = $this->request->getQuery('mes');
        $mes = is_string($pedido) && isset($meses[$pedido]) ? $pedido : $padrao->format('Y-m');

        $this->set([
            'titulo' => 'Relatórios',
            'subtitulo' => $meses[$mes] . ', só os seus gastos',
            'secao' => 'relatorios',
            'relatorio' => (new Relatorio($hoje))->doMes(new Date("$mes-01")),
            'meses' => $meses,
            'mes' => $mes,
            'lista' => new ListaDeCategorias(),
        ]);
    }

    /**
     * @return void
     */
    public function ano(): void
    {
        $hoje = Date::today();
        $padrao = DefinirLimite::primeiroMes($hoje);
        // Do ano em que o sistema começa até o de hoje, para os anos que passaram continuarem abertos.
        $primeiro = (new Date(GravarLancamento::INICIO))->year;
        $anos = range($primeiro, max($primeiro, $hoje->year));
        $pedido = $this->request->getQuery('ano');
        $ano = is_string($pedido) && ctype_digit($pedido) && in_array((int)$pedido, $anos, true) ? (int)$pedido : $padrao->year;

        $this->set([
            'titulo' => 'Relatórios',
            'subtitulo' => "Ano de $ano, só os seus gastos",
            'secao' => 'relatorios',
            'relatorio' => (new Relatorio($hoje))->doAno($ano),
            'anos' => array_combine(array_map('strval', $anos), array_map(fn(int $um): string => "Ano de $um", $anos)),
            // A aba do mês abre o de hoje ou, num ano que passou, dezembro dele.
            'mes' => $ano === $padrao->year ? $padrao : new Date("$ano-12-01"),
            'lista' => new ListaDeCategorias(),
        ]);
    }
}
