<?php
/**
 * Configurações (HU-05): a tela é comum aos dois perfis. O Pessoal passa o endereço do
 * cadastro das contas fixas e assinaturas (HU-31).
 *
 * @var \App\View\AppView $this
 */
?>
<?= $this->element('Financeiro.configuracoes/configuracoes', [
    'contasFixas' => '/pessoal/contas-fixas',
    'prazoDoLivre' => true,
    'unicaPessoa' => 'Sua mãe',
]) ?>
