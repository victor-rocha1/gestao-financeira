<?php
declare(strict_types=1);

namespace Victor\Controller;

use Cake\I18n\Date;

/**
 * Início do perfil Pessoal (HU-35; Figma: Co-dashboard e as variações Co-estado-*): o dinheiro
 * livre até o 5º dia útil, o resumo do mês e o checklist das contas fixas e das assinaturas
 * (HU-31). Sem a Abertura (HU-14), leva até ela.
 */
class InicioController extends AppController
{
    use DadosDoInicio;

    /**
     * @return void
     */
    public function index(): void
    {
        $hoje = Date::today();
        $this->set(['titulo' => $this->tituloDoInicio($hoje), 'secao' => 'inicio', 'inicio' => $this->dadosDoInicio($hoje)]);
    }
}
