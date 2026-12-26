<?php
/**
 * Abas do Lançar da empresa (HU-33; Figma: Co-vr-lanc-ar-gasto, Co-vr-lanc-ar-entrada e
 * Co-vr-lanc-ar-retirada). Uma aba por endereço: funciona sem JavaScript.
 *
 * @var \App\View\AppView $this
 * @var string $aba gasto, entrada ou retirada.
 * @var string $voltar Para onde volta depois de salvar.
 */
$consulta = '?' . http_build_query(['voltar' => $voltar]);
echo $this->element('Financeiro.navegacao/abas', ['nome' => 'O que lançar', 'aba' => $aba, 'abas' => [
    'gasto' => ['Gasto', '/vr/lancar' . $consulta],
    'entrada' => ['Entrada', '/vr/lancar/entrada' . $consulta],
    'retirada' => ['Retirada', '/vr/lancar/retirada' . $consulta],
]]);
