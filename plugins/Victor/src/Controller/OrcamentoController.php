<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Response;
use Cake\I18n\Date;
use Financeiro\Action\DefinirLimite;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\OrcamentoDoMes;

/**
 * Orçamento do perfil Pessoal (HU-28): quanto já foi usado de cada limite no mês. O mês vai
 * em ?mes=AAAA-MM; sem ele, ou fora da lista, o de hoje. Quem calcula é o OrcamentoDoMes.
 * Os tetos (o limite de cada categoria e a meta da fatura de cada cartão) se definem aqui mesmo, todos de uma vez, numa gaveta.
 */
class OrcamentoController extends AppController
{
    public function index(): void
    {
        $this->mostrar($this->request->getQuery('mes'));
        $this->set('tetos', null);
    }

    /**
     * Definir tetos: valem do mês de hoje em diante. Com erro, volta o que foi digitado.
     */
    public function tetos(): ?Response
    {
        $hoje = Date::today();
        $digitados = ['tetos' => [], 'faturas' => [], 'investimentos' => []];
        $erros = $digitados;
        if ($this->request->is('post')) {
            foreach (array_keys($digitados) as $campo) {
                $dados = $this->request->getData($campo);
                $digitados[$campo] = is_array($dados) ? $dados : [];
            }
            $erros = (new DefinirLimite($hoje))->todos($digitados['tetos'], $digitados['faturas'], $digitados['investimentos']);
            $quantos = array_sum(array_map(count(...), $erros));
            if ($quantos === 0) {
                $this->Flash->sucesso('Tetos salvos.');

                return $this->redirect('/pessoal/orcamento');
            }
            $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $quantos, $quantos === 1 ? 'campo' : 'campos'));
        }
        $this->mostrar(null);
        $this->set('tetos', (new OrcamentoDoMes($hoje))->camposDosTetos($digitados, $erros));

        return $this->render('index');
    }

    private function mostrar(mixed $pedido): void
    {
        $hoje = Date::today();
        $padrao = DefinirLimite::primeiroMes($hoje);
        $meses = array_filter(ListaDeMovimentacoes::periodos($hoje), fn(string $valor): bool => str_contains($valor, '-'), ARRAY_FILTER_USE_KEY);
        // Antes de o sistema começar, só o primeiro mês dele.
        $meses += [$padrao->format('Y-m') => Formatador::formatarMes($padrao->year, $padrao->month)];
        $mes = is_string($pedido) && isset($meses[$pedido]) ? $pedido : $padrao->format('Y-m');

        $servico = new OrcamentoDoMes($hoje);
        $this->set([
            'titulo' => 'Orçamento',
            'subtitulo' => $meses[$mes] . ', só os seus gastos',
            'secao' => 'orcamento',
            'orcamento' => $servico->ler(new Date("$mes-01")),
            'previstos' => $servico->previstos(new Date("$mes-01")),
            'metas' => $servico->metas(new Date("$mes-01")),
            'meses' => $meses,
            'mes' => $mes,
            'lista' => new ListaDeCategorias(),
        ]);
    }
}
