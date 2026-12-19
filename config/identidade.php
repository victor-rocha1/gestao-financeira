<?php
/**
 * Nomes do sistema, da empresa e dos perfis. Trocar aqui troca em todas as telas.
 *
 * Nas telas: <?= h(Configure::read('identidade.empresa.nome')) ?>
 * Escrever o nome da empresa direto numa tela reprova o NomeDaEmpresaNasTelasTest.
 *
 * Não mudam com o nome: a pasta plugins/VR, o endereço /vr e o código do perfil.
 * Este arquivo não tem segredo e vai para o repositório.
 */
$empresa = ['nome' => 'VR', 'logo' => 'img/logo-vr.svg'];
$pessoal = ['nome' => 'Pessoal', 'foto' => null];

return [
    'identidade' => [
        'sistema' => 'VR Finanças',
        'empresa' => $empresa,
        'pessoal' => $pessoal,
        // Os perfis pelo código do endereço (/pessoal, /vr), para o popup "Qual perfil abrir?" (HU-03).
        'perfis' => [
            'pessoal' => ['nome' => $pessoal['nome'], 'imagem' => $pessoal['foto'], 'descricao' => 'Suas finanças'],
            'vr' => ['nome' => $empresa['nome'], 'imagem' => $empresa['logo'], 'descricao' => 'Finanças da empresa'],
        ],
    ],
];
