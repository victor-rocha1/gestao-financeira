<?php
declare(strict_types=1);

namespace VR\Controller;

use Cake\I18n\Date;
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
        $this->set([
            'titulo' => 'Início',
            'secao' => 'inicio',
            'hoje' => $hoje,
            'livre' => (new LivreNoCaixa())->ler($hoje),
            'mes' => (new ResumoDoMes($hoje))->ler(),
            'proximos' => array_slice((new ContasAPagarDoMes())->ler($hoje)['pendentes'], 0, 3),
        ]);
    }
}
