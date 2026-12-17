<?php

use Plugins\Financeiro\FinanceiroServiceProvider;
use Plugins\Victor\VictorServiceProvider;
use Plugins\VR\VRServiceProvider;

$pastasDosPerfis = fn (string $perfil) => [
    "Plugins/{$perfil}/Http/Controllers",
    "Plugins/{$perfil}/Http/Requests",
    "Plugins/{$perfil}/database/seeders",
    "Plugins/{$perfil}/resources/views",
    "Plugins/{$perfil}/resources/css",
    "Plugins/{$perfil}/config",
    "Plugins/{$perfil}/routes",
    "Plugins/{$perfil}/tests",
];

it('tem as pastas da arquitetura', function (string $pasta) {
    expect(base_path($pasta))->toBeDirectory();
})->with([
    'app/Apoio',
    'app/Apoio/Regras',
    'Plugins/Financeiro/Actions',
    'Plugins/Financeiro/Services',
    'Plugins/Financeiro/Models',
    'Plugins/Financeiro/Enums',
    'Plugins/Financeiro/Http/Middleware',
    'Plugins/Financeiro/database/migrations',
    'Plugins/Financeiro/resources/views/components',
    'Plugins/Financeiro/tests',
    ...$pastasDosPerfis('Victor'),
    ...$pastasDosPerfis('VR'),
]);

it('registra os três módulos', function (string $provider) {
    expect(app()->getProviders($provider))->not->toBeEmpty();
})->with([
    FinanceiroServiceProvider::class,
    VictorServiceProvider::class,
    VRServiceProvider::class,
]);

it('registra os namespaces de view dos módulos', function () {
    expect(array_keys(app('view')->getFinder()->getHints()))
        ->toContain('financeiro', 'victor', 'vr');
});

it('carrega as migrations do financeiro', function () {
    $caminhos = array_map('realpath', app('migrator')->paths());

    expect($caminhos)->toContain(realpath(base_path('Plugins/Financeiro/database/migrations')));
});
