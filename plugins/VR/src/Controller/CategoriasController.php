<?php
declare(strict_types=1);

namespace VR\Controller;

use Cake\Core\Configure;
use Financeiro\Controller\TelaDeCategorias;

/**
 * Categorias da empresa (HU-33 F8; Figma: Co-vr-categorias e Ce-vr-categorias): a mesma tela
 * do Pessoal (TelaDeCategorias), com as categorias da empresa e sem limite por mês.
 */
class CategoriasController extends AppController
{
    use TelaDeCategorias;

    /**
     * @return array{lista: string, secao: string, voltar: string, titulo: string, subtitulo: string, gastos: string, limites: bool}
     */
    protected function telaDeCategorias(): array
    {
        return [
            'lista' => '/vr/categorias',
            'secao' => 'categorias',
            'voltar' => '/vr/relatorios',
            'titulo' => 'Categorias da ' . Configure::read('identidade.empresa.nome'),
            'subtitulo' => 'Não aparecem no perfil Pessoal',
            'gastos' => 'Gastos da empresa',
            'limites' => false,
        ];
    }
}
