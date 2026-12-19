<?php
declare(strict_types=1);

namespace App\Controller;

use App\Middleware\CabecalhosDeSegurancaMiddleware;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;

/**
 * Página de conferência dos componentes, para comparar com o Figma.
 * A rota só existe com debug ligado; a checagem aqui é a segunda trava.
 */
class ConferenciaController extends AppController
{
    /**
     * A conferência só mostra componentes com números de exemplo: abre sem login, só com debug.
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authentication->addUnauthenticatedActions(['index']);
    }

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
        // As amostras de cor usam style="background: var(--cor-...)": só aqui, no computador.
        $this->response = $this->response->withHeader(
            'Content-Security-Policy',
            CabecalhosDeSegurancaMiddleware::politica(producao: false) . "; style-src-attr 'unsafe-inline'",
        );
    }
}
