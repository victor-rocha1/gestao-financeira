<?php
declare(strict_types=1);

namespace Victor\Controller;

use Financeiro\Service\PosicaoDeAbertura;

/**
 * Início do perfil Pessoal. O resumo do mês entra na etapa 9.
 */
class InicioController extends AppController
{
    /**
     * Página inicial do perfil, por enquanto no estado vazio.
     */
    public function index(): void
    {
        // Enquanto os passos 1 e 2 da Abertura (HU-14) não estiverem feitos, o Início leva até ela.
        $this->set([
            'titulo' => 'Início',
            'secao' => 'inicio',
            'abertura' => (new PosicaoDeAbertura())->ler()['passo'] < 3,
        ]);
    }
}
