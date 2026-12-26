<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use Cake\I18n\Date;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\Relatorio;

/**
 * Relatórios (HU-29 e HU-30; na empresa, HU-33 F7): o mês, com o mês em ?mes=AAAA-MM, e o ano,
 * com o ano em ?ano=AAAA. Sem eles, ou fora da lista, o de hoje. Quem calcula é o Relatorio.
 * Igual nos dois perfis: as telas são os elementos Financeiro.relatorio_mes e relatorio_ano.
 */
trait TelaDeRelatorios
{
    use EscolhaDePeriodo;

    /**
     * O endereço do perfil, como `/pessoal` ou `/vr` (no AppController de cada perfil).
     */
    abstract protected function enderecoDoPerfil(): string;

    /**
     * O fim do subtítulo: de quem são os gastos.
     */
    protected function deQuemSaoOsGastos(): string
    {
        return 'só os seus gastos';
    }

    /**
     * Os títulos dos blocos do mês e se o segundo é "De onde veio o dinheiro?" (as entradas por
     * categoria) no lugar de "Como paguei".
     *
     * @return array{sobrou: string, foi: string, deOndeVeio: bool}
     */
    protected function blocosDoRelatorio(): array
    {
        return ['sobrou' => 'Sobrou dinheiro no fim do mês?', 'foi' => 'Para onde foi o dinheiro?', 'deOndeVeio' => false];
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $hoje = Date::today();
        ['mes' => $inicio, 'meses' => $meses] = $this->mesEscolhido($hoje);
        $mes = $inicio->format('Y-m');

        $this->set([
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'titulo' => 'Relatórios',
            'subtitulo' => $meses[$mes] . ', ' . $this->deQuemSaoOsGastos(),
            'secao' => 'relatorios',
            'relatorio' => (new Relatorio($hoje))->doMes($inicio),
            'blocos' => $this->blocosDoRelatorio(),
            'entradas' => $this->blocosDoRelatorio()['deOndeVeio'] ? (new Relatorio($hoje))->entradasDoMes($inicio) : [],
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
        ['ano' => $ano, 'anos' => $anos, 'mes' => $mes] = $this->anoEscolhido($hoje);

        $this->set([
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'titulo' => 'Relatórios',
            'subtitulo' => "Ano de $ano, " . $this->deQuemSaoOsGastos(),
            'secao' => 'relatorios',
            'relatorio' => (new Relatorio($hoje))->doAno($ano),
            'anos' => $anos,
            'mes' => $mes,
            'lista' => new ListaDeCategorias(),
        ]);
    }
}
