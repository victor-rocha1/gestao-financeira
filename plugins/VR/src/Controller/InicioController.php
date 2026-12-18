<?php
declare(strict_types=1);

namespace VR\Controller;

/**
 * Início do perfil da empresa. O resumo do mês entra na etapa 9.
 */
class InicioController extends AppController
{
    /**
     * Página inicial do perfil, por enquanto no estado vazio.
     */
    public function index(): void
    {
        $this->set(['titulo' => 'Início', 'secao' => 'inicio']);
    }
}
