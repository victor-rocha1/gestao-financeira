<?php
declare(strict_types=1);

namespace Victor\Controller;

/**
 * Configurações do perfil Pessoal (HU-05). A tela é comum aos dois perfis (Financeiro.configuracoes).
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
