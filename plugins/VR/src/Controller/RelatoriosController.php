<?php
declare(strict_types=1);

namespace VR\Controller;

use Cake\Core\Configure;
use Financeiro\Controller\TelaDeRelatorios;

/**
 * Relatórios da empresa (HU-33 F7), como no Pessoal (trait TelaDeRelatorios).
 */
class RelatoriosController extends AppController
{
    use TelaDeRelatorios;

    protected function deQuemSaoOsGastos(): string
    {
        return 'só os gastos da empresa';
    }

    protected function blocosDoRelatorio(): array
    {
        $empresa = (string)Configure::read('identidade.empresa.nome');

        return ['sobrou' => "Sobrou dinheiro na $empresa?", 'foi' => "Com o que a $empresa gastou?", 'deOndeVeio' => true];
    }
}
