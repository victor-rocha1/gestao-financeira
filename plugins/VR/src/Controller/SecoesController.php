<?php
declare(strict_types=1);

namespace VR\Controller;

/**
 * A tela "Menu" do celular no perfil da empresa (HU-04): as seções que não cabem na barra. Desde
 * a HU-33, toda seção da empresa tem a tela de verdade.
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
