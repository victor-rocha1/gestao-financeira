<?php

function coresDoTema(): array
{
    $css = file_get_contents(resource_path('css/app.css'));
    preg_match_all('/^\s*(--color-[a-z0-9-]+)\s*:\s*([^;]+);/m', $css, $partes, PREG_SET_ORDER);

    return collect($partes)->mapWithKeys(fn ($parte) => [$parte[1] => trim($parte[2])])->all();
}

it('liga os papéis de cor da arquitetura às variáveis', function () {
    expect(coresDoTema())->toBe([
        '--color-principal' => 'var(--cor-principal)',
        '--color-secundaria' => 'var(--cor-secundaria)',
        '--color-fundo' => 'var(--cor-fundo)',
        '--color-texto' => 'var(--cor-texto)',
        '--color-borda' => 'var(--cor-borda)',
        '--color-sucesso' => 'var(--cor-sucesso)',
        '--color-atencao' => 'var(--cor-atencao)',
        '--color-erro' => 'var(--cor-erro)',
        '--color-info' => 'var(--cor-info)',
    ]);
});

it('toda cor do tema vem de uma variável', function () {
    foreach (coresDoTema() as $nome => $valor) {
        expect($valor)->toMatch('/^var\(--cor-[a-z0-9-]+\)$/', "{$nome} tem cor fixa: {$valor}");
    }
});

it('o tailwind lê as views dos módulos', function () {
    expect(file_get_contents(resource_path('css/app.css')))
        ->toContain("@source '../../Plugins/**/*.blade.php';");
});

it('o alpine usado é a versão compatível com a política de conteúdo', function () {
    expect(file_get_contents(resource_path('js/app.js')))
        ->toContain("from '@alpinejs/csp'")
        ->and(json_decode(file_get_contents(base_path('package.json')), true)['dependencies'] ?? [])
        ->toHaveKey('@alpinejs/csp');
});
