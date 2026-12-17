<?php

namespace Plugins\VR;

use Illuminate\Support\ServiceProvider;

/**
 * Telas, menu e categorias do perfil da empresa.
 * O nome da empresa nas telas vem de config/identidade.php.
 */
class VRServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/resources/views', 'vr');
    }
}
