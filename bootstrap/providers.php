<?php

use App\Providers\AppServiceProvider;
use Plugins\Financeiro\FinanceiroServiceProvider;
use Plugins\Victor\VictorServiceProvider;
use Plugins\VR\VRServiceProvider;

return [
    AppServiceProvider::class,
    FinanceiroServiceProvider::class,
    VictorServiceProvider::class,
    VRServiceProvider::class,
];
