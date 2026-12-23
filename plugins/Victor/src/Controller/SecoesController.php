<?php
declare(strict_types=1);

namespace Victor\Controller;

/**
 * Tela "Menu" do celular do perfil Pessoal (HU-04).
 */
class SecoesController extends AppController
{
    /**
     * Tela "Menu" do celular: as seções que não cabem na barra.
     *
     * @return void
     */
    public function menu(): void
    {
        $this->set(['titulo' => 'Menu', 'secao' => 'menu']);
    }
}
