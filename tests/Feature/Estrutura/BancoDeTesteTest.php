<?php

use Illuminate\Support\Facades\DB;

it('usa o banco de teste', function () {
    expect(DB::connection()->getDriverName())->toBe('mariadb')
        ->and(DB::connection()->getDatabaseName())->toBe('gestao_financeira_teste');
});

it('usa mariadb 11.4', function () {
    expect(DB::scalar('select version()'))->toStartWith('11.4')->toContain('MariaDB');
});

it('o usuário só enxerga os dois bancos', function () {
    $bancos = collect(DB::select('show databases'))->map(fn ($linha) => $linha->Database)->sort()->values()->all();

    expect($bancos)->toBe(['gestao_financeira', 'gestao_financeira_teste', 'information_schema']);
});

it('ignora o cache de config do desenvolvimento', function () {
    expect(str_replace('\\', '/', app()->getCachedConfigPath()))->toEndWith('bootstrap/cache/config.testing.php');
});

it('aborta se o teste apontar para outro banco', function () {
    config(['database.connections.mariadb.database' => 'gestao_financeira']);

    expect(fn () => $this->garantirBancoDeTeste())->toThrow(RuntimeException::class, 'gestao_financeira_teste');
});
