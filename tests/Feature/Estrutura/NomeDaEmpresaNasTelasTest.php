<?php

use Symfony\Component\Finder\Finder;

/**
 * Devolve as linhas em que o nome da empresa aparece escrito direto.
 * O nome nas telas vem de config('identidade.empresa.nome').
 * Endereço (/vr) e código do perfil (vr) são minúsculos e ficam de fora.
 */
function trechosComNomeDaEmpresa(string $conteudo): array
{
    $trechos = [];

    foreach (preg_split('/\R/', $conteudo) as $numero => $linha) {
        if (preg_match('/\bVR\b/', $linha)) {
            $trechos[$numero + 1] = trim($linha);
        }
    }

    return $trechos;
}

it('acha o nome escrito direto', function () {
    expect(trechosComNomeDaEmpresa('<p>Livre no caixa da VR</p>'))->toHaveCount(1);
});

it('aceita o nome vindo da identidade', function () {
    expect(trechosComNomeDaEmpresa("<p>Livre no caixa da {{ config('identidade.empresa.nome') }}</p>"))->toBeEmpty();
});

it('aceita o endereço e o código internos', function () {
    expect(trechosComNomeDaEmpresa('<a href="/vr/contas">'))->toBeEmpty()
        ->and(trechosComNomeDaEmpresa("@include('vr::inicio')"))->toBeEmpty();
});

it('nenhuma tela tem o nome da empresa escrito direto', function () {
    $telas = Finder::create()->files()->name('*.blade.php')->in(array_filter([
        resource_path('views'),
        ...glob(base_path('Plugins/*/resources/views'), GLOB_ONLYDIR),
    ], 'is_dir'));

    $encontrados = [];

    foreach ($telas as $tela) {
        foreach (trechosComNomeDaEmpresa($tela->getContents()) as $linha => $trecho) {
            $encontrados[] = "{$tela->getRelativePathname()}:{$linha} {$trecho}";
        }
    }

    expect($encontrados)->toBeEmpty(
        "Use config('identidade.empresa.nome') no lugar de:\n".implode("\n", $encontrados)
    );
});
