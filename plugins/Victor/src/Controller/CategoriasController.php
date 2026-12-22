<?php
declare(strict_types=1);

namespace Victor\Controller;

use Financeiro\Controller\TelaDeCategorias;

/**
 * Categorias do perfil Pessoal (HU-08 e HU-27): a tela é a do Financeiro (TelaDeCategorias).
 */
class CategoriasController extends AppController
{
    use TelaDeCategorias;

    /**
     * @return array{lista: string, secao: string, voltar: string}
     */
    protected function telaDeCategorias(): array
    {
        return ['lista' => '/pessoal/categorias', 'secao' => 'orcamento', 'voltar' => '/pessoal/orcamento'];
    }
}
