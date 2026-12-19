<?php
declare(strict_types=1);

namespace VR\Controller;

/**
 * Configurações do perfil da empresa (HU-05). A tela é comum aos dois perfis (Financeiro.configuracoes).
 */
class ConfiguracoesController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $this->set(['titulo' => 'Configurações', 'secao' => 'configuracoes']);
    }
}
