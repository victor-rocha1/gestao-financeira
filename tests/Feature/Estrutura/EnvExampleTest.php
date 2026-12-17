<?php

function lerEnvExample(): array
{
    $valores = [];

    foreach (file(base_path('.env.example'), FILE_IGNORE_NEW_LINES) as $linha) {
        if (preg_match('/^\s*([A-Z0-9_]+)=(.*)$/', $linha, $partes)) {
            $valores[$partes[1]] = trim($partes[2], " \t\"'");
        }
    }

    return $valores;
}

it('não tem valor em nenhuma chave sensível', function () {
    $sensiveis = array_filter(
        lerEnvExample(),
        fn (string $chave) => preg_match('/(PASSWORD|SECRET|KEY|TOKEN|CLIENT_ID)$/', $chave),
        ARRAY_FILTER_USE_KEY,
    );

    expect($sensiveis)->not->toBeEmpty()
        ->and(array_filter($sensiveis))->toBeEmpty();
});

it('aponta para o mariadb local', function () {
    expect(lerEnvExample())->toMatchArray([
        'DB_CONNECTION' => 'mariadb',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_DATABASE' => 'gestao_financeira',
        'DB_USERNAME' => '',
        'DB_PASSWORD' => '',
        'DB_ROOT_PASSWORD' => '',
        'SESSION_DRIVER' => 'file',
        'CACHE_STORE' => 'file',
        'QUEUE_CONNECTION' => 'sync',
    ]);
});
