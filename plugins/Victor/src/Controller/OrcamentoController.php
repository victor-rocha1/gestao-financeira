<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\DefinirLimite;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\OrcamentoDoMes;

/**
 * Orçamento do perfil Pessoal (HU-28): quanto já foi usado de cada limite no mês. O mês vai
 * em ?mes=AAAA-MM; sem ele, ou fora da lista, o de hoje. Quem calcula é o OrcamentoDoMes.
 */
class OrcamentoController extends AppController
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
            'titulo' => 'Orçamento',
            'subtitulo' => $meses[$mes] . ', só os seus gastos',
            'secao' => 'orcamento',
            'orcamento' => (new OrcamentoDoMes($hoje))->ler(new Date("$mes-01")),
            'meses' => $meses,
            'mes' => $mes,
            'lista' => new ListaDeCategorias(),
        ]);
    }
}
