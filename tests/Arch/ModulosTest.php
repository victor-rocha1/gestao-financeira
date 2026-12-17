<?php

arch('o financeiro não conhece os perfis')
    ->expect('Plugins\Financeiro')
    ->not->toUse(['Plugins\Victor', 'Plugins\VR']);

arch('o perfil pessoal não usa o da empresa')
    ->expect('Plugins\Victor')
    ->not->toUse('Plugins\VR');

arch('o perfil da empresa não usa o pessoal')
    ->expect('Plugins\VR')
    ->not->toUse('Plugins\Victor');
