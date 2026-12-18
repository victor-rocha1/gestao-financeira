<?php
declare(strict_types=1);

namespace VR\Controller;

use App\Controller\AppController as BaseController;

/**
 * Base dos controllers do plugin VR.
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
