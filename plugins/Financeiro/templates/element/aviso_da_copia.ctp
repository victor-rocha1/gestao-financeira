<?php
/**
 * O aviso de que a cópia diária falhou ou parou, no Início dos dois perfis (HT-08).
 *
 * @var \App\View\AppView $this
 * @var string|null $problemaDaCopia CopiaDeSeguranca::problema()
 * @var string $configuracoes Endereço das Configurações do perfil, onde se baixa uma cópia.
 */
if (empty($problemaDaCopia)) {
    return;
}
echo $this->element('aviso_fixo', [
    'tipo' => 'erro',
    'titulo' => 'Seus dados estão sem cópia de segurança em dia',
    'texto' => $problemaDaCopia,
    'link' => '<a class="botao botao--discreto" href="' . h($this->Url->build($configuracoes)) . '">Baixar uma cópia agora</a>',
]);
