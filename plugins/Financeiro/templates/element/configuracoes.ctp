<?php
/**
 * Configurações (Figma: Co-configurac-o-es e Ce-configurac-o-es), comum aos dois perfis (HU-05).
 * As preferências (HU-37) são da pessoa e valem nos dois perfis; o prazo do livre é do perfil.
 *
 * Sair e "Sair de todos os aparelhos" são do sistema (a sessão é da pessoa, não do perfil):
 * formulários POST com o token do CSRF, que o FormHelper põe sozinho.
 *
 * @var \App\View\AppView $this
 * @var string|null $contasFixas Endereço do cadastro das contas fixas e assinaturas (HU-31), no
 *   perfil que tem o checklist. Sem ele, o bloco não aparece.
 * @var bool $prazoDoLivre Se o perfil escolhe o prazo do livre (na empresa, é sempre o fim do mês).
 * @var string|null $unicaPessoa Como chamar a pessoa quando só uma guarda dinheiro ("Sua mãe").
 * @var string $enderecoDoPerfil
 * @var array{tema: string, valores_ocultos: bool, dias_aviso_vencimento: int|null} $preferencias
 * @var string $livreAte quinto_dia_util ou fim_do_mes
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, guardado: list<array{conta: \Financeiro\Model\Entity\Conta, valor: int}>, total: int}> $pessoas
 * @var array{titulo: string, descricao: string, url: string|null} $abertura
 * @var array{gastos: int, comSubcategorias: bool} $categorias
 * @var array{configurada: bool, ultima: \Cake\I18n\DateTime|null} $copia A cópia de segurança dos dois perfis.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;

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

// Preferências: cada interruptor envia a escolha contrária à de agora.
$guardar = $enderecoDoPerfil . '/configuracoes/preferencias';
$tema = $preferencias['tema'];
$avisa = $preferencias['dias_aviso_vencimento'] !== null;
$ajustes = '';
foreach ([
    ['Abrir com valores ocultos', 'Útil em lugares públicos', $preferencias['valores_ocultos'], 'valores_ocultos', '0', '1'],
    ['Tema escuro', 'Sempre, em qualquer aparelho', $tema === 'escuro', 'tema', 'claro', 'escuro'],
    ['Seguir o aparelho', 'Claro ou escuro, como o celular ou o computador', $tema === 'sistema', 'tema', 'claro', 'sistema'],
    ['Avisar três dias antes do vencimento', 'Aviso dentro do sistema', $avisa, 'dias_aviso_vencimento', '', '3'],
] as [$nome, $texto, $ligado, $campo, $desligar, $ligar]) {
    $ajustes .= $this->element('interruptor', [
        'titulo' => $nome,
        'descricao' => $texto,
        'ligado' => $ligado,
        'url' => $guardar,
        'campo' => $campo,
        'valor' => $ligado ? $desligar : $ligar,
    ]);
}
if (!empty($prazoDoLivre)) {
    // Trocar já guarda (Alpine `filtros`); sem JavaScript, o botão.
    $ajustes .= $this->Form->create(null, ['url' => $guardar, 'x-data' => 'filtros', 'x-on:change' => 'enviar'])
        . '<div class="campo configuracoes__prazo"><label class="campo__rotulo" for="livre-ate">Calcular o disponível até</label>'
        . $this->Form->select('livre_ate', [
            'quinto_dia_util' => 'O 5º dia útil do mês seguinte',
            'fim_do_mes' => 'O fim do mês',
        ], ['id' => 'livre-ate', 'class' => 'campo__entrada', 'value' => $livreAte])
        . '<noscript>' . $botao(['texto' => 'Guardar', 'variacao' => 'secundario', 'tipo' => 'submit']) . '</noscript></div>'
        . $this->Form->end();
}

$guardam = '';
foreach ($pessoas as $pessoa) {
    $onde = array_map(fn(array $item): string => (string)preg_replace('/^Conta\s+/u', '', (string)$item['conta']->nome), $pessoa['guardado']);
    $ultimo = array_pop($onde);
    $guardam .= $linha([
        'titulo' => count($pessoas) === 1 && !empty($unicaPessoa) ? $unicaPessoa : (string)$pessoa['conta']->nome,
        'descricao' => $ultimo === null ? 'Sem dinheiro guardado agora' : 'Guarda dinheiro no ' . ($onde === [] ? '' : implode(', ', $onde) . ' e ') . $ultimo,
        'icone' => 'user',
        'cor' => 'petroleo',
        'valor' => Formatador::formatarMoeda($pessoa['total']),
    ]);
}
if ($guardam === '') {
    $guardam = '<p class="configuracoes__vazio">Ninguém guarda dinheiro nas suas contas.</p>';
}

$dados = $linha($abertura + ['icone' => 'calendar-blank'])
    . $linha([
        'titulo' => 'Categorias',
        'descricao' => $categorias['gastos'] . ' de gastos' . ($categorias['comSubcategorias'] ? ', com subcategorias' : ''),
        'icone' => 'tag',
        'url' => $enderecoDoPerfil . '/categorias',
    ]);
// Baixar é um POST: gera a cópia na hora. É um arquivo, não uma tela (data-recarregar). Sem a chave no servidor, a linha só diz o que falta.
$baixar = [
    'titulo' => 'Baixar cópia de segurança',
    'icone' => 'download-simple',
    'descricao' => $copia['ultima'] === null ? 'Os dois perfis, num arquivo criptografado' : 'Última em ' . Formatador::formatarData(new Date($copia['ultima'])),
];
$dados .= $copia['configurada']
    ? $this->Form->create(null, ['url' => $enderecoDoPerfil . '/configuracoes/copia', 'data-recarregar' => true]) . $linha($baixar + ['tipo' => 'submit']) . $this->Form->end()
    : $linha(['descricao' => 'Falta a chave: preencha COPIA_CHAVE no .env'] + $baixar);
$dados .= $linha([
    'titulo' => 'Restaurar uma cópia',
    'descricao' => 'Mostra o que muda antes de aplicar',
    'icone' => 'repeat',
    'url' => $enderecoDoPerfil . '/configuracoes/restaurar',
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
        <?= $bloco('preferencias', 'Preferências', $ajustes) ?>
        <?= $bloco('pessoas', 'Pessoas', $guardam) ?>
    </div>
    <div class="configuracoes__coluna">
        <?= $bloco('dados', 'Dados', $dados) ?>
        <?= $bloco('seguranca', 'Segurança', $seguranca) ?>
    </div>
</div>
<?= $this->element('modal', [
    'id' => 'confirmar-sair-de-todos',
    'titulo' => 'Sair de todos os aparelhos?',
    'conteudo' => $confirmar,
]) ?>
