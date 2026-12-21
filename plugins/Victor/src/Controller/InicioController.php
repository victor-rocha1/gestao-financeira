<?php
declare(strict_types=1);

namespace Victor\Controller;

use Cake\I18n\Date;
use Financeiro\Action\DefinirLimite;
use Financeiro\Service\ChecklistDoMes;
use Financeiro\Service\PosicaoDeAbertura;

/**
 * Início do perfil Pessoal: o checklist das contas fixas e das assinaturas do mês (HU-31). O
 * resto do resumo do mês entra na etapa 9.
 */
class InicioController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        // Enquanto os passos 1 e 2 da Abertura (HU-14) não estiverem feitos, o Início leva até ela.
        $abertura = (new PosicaoDeAbertura())->ler()['passo'] < 3;
        $hoje = Date::today();
        $this->set([
            'titulo' => 'Início',
            'secao' => 'inicio',
            'abertura' => $abertura,
            // Antes de 2027 o checklist mostra janeiro, o primeiro mês das contas cadastradas.
            'checklist' => $abertura ? null : (new ChecklistDoMes($hoje))->ler(DefinirLimite::primeiroMes($hoje)),
        ]);
    }
}
