<?php

it('define os nomes do sistema, da empresa e do perfil pessoal', function () {
    expect(config('identidade'))->toBe([
        'sistema' => 'VR Finanças',
        'empresa' => ['nome' => 'VR', 'logo' => 'img/logo-vr.svg'],
        'pessoal' => ['nome' => 'Pessoal', 'foto' => null],
    ]);
});
