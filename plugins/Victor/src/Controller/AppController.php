<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Controller\AppController as BaseController;

/**
 * Base dos controllers do plugin Victor.
 */
class AppController extends BaseController
{
    /**
     * Toda tela do perfil abre com o menu (layout `perfil`, HU-04).
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()->setLayout('perfil');
    }
}
