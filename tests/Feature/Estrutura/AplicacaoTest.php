<?php

it('roda no laravel 13', function () {
    expect(app()->version())->toStartWith('13.');
});

it('usa o fuso de são paulo', function () {
    expect(config('app.timezone'))->toBe('America/Sao_Paulo');
});

it('usa o português do brasil', function () {
    expect(config('app.locale'))->toBe('pt_BR')
        ->and(config('app.fallback_locale'))->toBe('pt_BR');
});
