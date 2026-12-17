<?php

it('o arquivo tem as seções obrigatórias', function (string $arquivo, array $secoes) {
    expect(base_path($arquivo))->toBeFile();

    $texto = file_get_contents(base_path($arquivo));

    foreach ($secoes as $secao) {
        expect($texto)->toContain("## {$secao}");
    }
})->with([
    'README' => ['README.md', ['Requisitos', 'Como rodar', 'Testes']],
    'CLAUDE.md' => ['CLAUDE.md', ['Stack', 'Comandos', 'Estrutura', 'Diretriz principal', 'Critérios de pronto', 'Publicação', 'Commits']],
]);

it('o claude.md traz o padrão de commits com o código da história', function () {
    expect(file_get_contents(base_path('CLAUDE.md')))
        ->toContain('tipo(código da história): descrição')
        ->toContain('feat(HU-01): adiciona botão Entrar com o Google');
});

it('os testes rodam com um comando só', function () {
    $scripts = json_decode(file_get_contents(base_path('composer.json')), true)['scripts'];

    expect($scripts['test'])->toContain('@php artisan test');
});
