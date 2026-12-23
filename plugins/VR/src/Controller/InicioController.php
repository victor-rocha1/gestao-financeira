<?php
declare(strict_types=1);

namespace VR\Controller;

use App\Apoio\Formatador;
use App\Copia\CopiaDeSeguranca;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Financeiro\Service\AvisosDeVencimento;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\LivreNoCaixa;
use Financeiro\Service\ResumoDoMes;

/**
 * Início da empresa (HU-33 F4; Figma: Co-vr-ini-cio e Co-vr-ini-cio-sem-lanc-amentos): o livre
 * no caixa, o mês (entrou, gastos, retirou, ficou), os próximos pagamentos e as categorias que
 * mais gastaram.
 */
class InicioController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $hoje = Date::today();
        $contas = (new ContasAPagarDoMes())->ler($hoje);
        // Os próximos vencimentos: de hoje em diante (as atrasadas já estão no livre).
        $proximos = array_values(array_filter($contas['pendentes'], fn(array $item): bool => !$item['vence_em']->lessThan($hoje)));
        $this->set([
            // O mês, como no Figma; o item aceso no menu diz que é o Início.
            'titulo' => Formatador::formatarMes($hoje->year, $hoje->month),
            'secao' => 'inicio',
            'hoje' => $hoje,
            'livre' => (new LivreNoCaixa())->ler($hoje, $contas),
            'mes' => (new ResumoDoMes($hoje))->ler(),
            'problemaDaCopia' => (new CopiaDeSeguranca())->problema(DateTime::now()),
            'avisos' => (new AvisosDeVencimento())->ler($hoje, $this->request->getAttribute('preferencias')['dias_aviso_vencimento'] ?? null, $contas),
            'proximos' => array_slice($proximos, 0, 3),
        ]);
    }
}
