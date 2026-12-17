<?php

it('usa o nome do sistema da identidade no título', function () {
    $this->withoutVite();
    config(['identidade.sistema' => 'Nome de teste']);

    expect(view('layouts.app')->render())
        ->toContain('<title>Nome de teste</title>')
        ->toContain('<html lang="pt-BR">');
});

it('carrega o css e o javascript pelo vite', function () {
    $this->withoutVite();

    expect(view('layouts.app')->render())->not->toContain('fonts.bunny.net');
    expect(file_get_contents(resource_path('views/layouts/app.blade.php')))
        ->toContain("@vite(['resources/css/app.css', 'resources/js/app.js'])");
});
