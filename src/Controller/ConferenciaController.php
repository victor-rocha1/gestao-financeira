<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;

/**
 * Página de conferência dos componentes, para comparar com o Figma.
 * A rota só existe com debug ligado; a checagem aqui é a segunda trava.
 */
class ConferenciaController extends AppController
{
    /**
     * Mostra cores, tipografia e componentes, com números marcados como exemplo.
     *
     * @return void
     */
    public function index(): void
    {
        if (!Configure::read('debug')) {
            throw new NotFoundException();
        }
    }
}
