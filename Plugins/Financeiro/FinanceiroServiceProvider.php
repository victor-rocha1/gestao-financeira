<?php

namespace Plugins\Financeiro;

use Illuminate\Support\ServiceProvider;

/**
 * Módulo comum aos dois perfis: regras financeiras, sem telas próprias.
 * Não conhece Victor nem VR (tests/Arch/ModulosTest.php).
 */
class FinanceiroServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'financeiro');
    }
}
