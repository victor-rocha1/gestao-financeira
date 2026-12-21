<?php
/**
 * Configurações (Figma: Co-configurac-o-es e Ce-configurac-o-es), comum aos dois perfis (HU-05).
 * Nesta etapa só a Segurança funciona; Preferências, Pessoas e Dados chegam nas etapas deles.
 *
 * Sair e "Sair de todos os aparelhos" são do sistema (a sessão é da pessoa, não do perfil):
 * formulários POST com o token do CSRF, que o FormHelper põe sozinho.
 *
 * @var \App\View\AppView $this
 * @var string|null $contasFixas Endereço do cadastro das contas fixas e assinaturas (HU-31), no
 *   perfil que tem o checklist. Sem ele, o bloco não aparece.
 */
$emBreve = '<p class="configuracoes__em-breve">Chega numa próxima etapa.</p>';
$bloco = fn(string $id, string $titulo, string $conteudo): string => $this->element('secao', [
    'id' => $id,
    'titulo' => $titulo,
    'conteudo' => $conteudo,
    'complemento' => null,
    'descricao' => null,
]);
// O element() junta as variáveis da tela com as passadas: cada linha e cada botão levam todas
// as chaves, para que uma variável da tela (url, tipo, descricao...) não os mude.
$linha = fn(array $dados): string => $this->element('linha', $dados + [
    'descricao' => null,
    'cor' => 'principal',
    'url' => null,
    'tipo' => null,
    'valor' => null,
    'complemento' => null,
    'atributos' => [],
]);
$botao = fn(array $dados): string => $this->element('botao', $dados + [
    'variacao' => 'principal',
    'icone' => null,
    'imagem' => null,
    'tipo' => 'button',
    'url' => null,
    'desativado' => false,
    'carregando' => false,
    'atributos' => [],
]);

$seguranca = $linha([
    'titulo' => 'Conta Google',
    'descricao' => 'Só a sua conta pode entrar',
    'icone' => 'lock',
])
    . $this->Form->create(null, ['url' => '/sair'])
    . $linha(['titulo' => 'Sair', 'descricao' => 'Só neste aparelho', 'icone' => 'sign-out', 'tipo' => 'submit'])
    . $this->Form->end()
    . $linha([
        'titulo' => 'Sair de todos os aparelhos',
        'descricao' => 'Pede o login de novo',
        'icone' => 'sign-out',
        'tipo' => 'button',
        'atributos' => [
            'aria-haspopup' => 'dialog',
            'x-data' => 'modal',
            'data-modal' => 'confirmar-sair-de-todos',
            'x-on:click' => 'abrir',
        ],
    ]);

// O foco abre no Cancelar: sair de todos não deve ser o caminho de um Enter distraído.
$confirmar = '<p class="modal__texto">Todos os aparelhos, inclusive este, vão pedir o login de novo.</p>'
    . $this->Form->create(null, ['url' => '/sair-de-todos', 'class' => 'modal__acoes'])
    . $botao([
        'texto' => 'Cancelar',
        'variacao' => 'secundario',
        'atributos' => ['x-on:click' => 'fechar', 'autofocus' => 'autofocus'],
    ])
    . $botao(['texto' => 'Sair de todos', 'variacao' => 'perigo', 'tipo' => 'submit'])
    . $this->Form->end();
?>
<div class="configuracoes">
    <div class="configuracoes__coluna">
        <?php if (!empty($contasFixas)) : ?>
        <?= $bloco('contas-do-mes', 'Contas do mês', $linha([
            'titulo' => 'Contas fixas e assinaturas',
            'descricao' => 'O checklist do Início',
            'icone' => 'list-checks',
            'url' => $contasFixas,
        ])) ?>
        <?php endif; ?>
        <?= $bloco('preferencias', 'Preferências', $emBreve) ?>
        <?= $bloco('pessoas', 'Pessoas', $emBreve) ?>
    </div>
    <div class="configuracoes__coluna">
        <?= $bloco('dados', 'Dados', $emBreve) ?>
        <?= $bloco('seguranca', 'Segurança', $seguranca) ?>
    </div>
</div>
<?= $this->element('modal', [
    'id' => 'confirmar-sair-de-todos',
    'titulo' => 'Sair de todos os aparelhos?',
    'conteudo' => $confirmar,
]) ?>
