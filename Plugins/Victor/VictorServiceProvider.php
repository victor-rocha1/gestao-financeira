<?php

namespace Plugins\Victor;

use Illuminate\Support\ServiceProvider;

/**
 * Telas, menu e categorias do perfil Pessoal.
 */
class VictorServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/resources/views', 'victor');
    }
}
