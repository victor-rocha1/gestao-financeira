<?php
/**
 * Conferência dos componentes com o Figma (Guia visual e Componentes).
 * Só com debug ligado. Todo número aqui é exemplo, nunca dado real.
 *
 * @var \App\View\AppView $this
 */
use Cake\Core\Configure;

$cores = [
    'Marca' => ['principal', 'principal-forte', 'principal-suave', 'sobre-principal'],
    'Superfície' => ['fundo', 'painel', 'rebaixada', 'menu', 'menu-ativo'],
    'Linha e texto' => ['borda', 'borda-controle', 'texto', 'texto-secundario', 'texto-menu'],
    'Estado' => ['sucesso', 'sucesso-suave', 'atencao', 'atencao-suave', 'erro', 'erro-suave', 'info', 'info-suave'],
    'Corte e faixa' => [
        'corte-pendentes', 'corte-reservas', 'corte-mae', 'faixa-verde', 'faixa-amarela', 'faixa-vermelha',
    ],
    'Cartão' => [
        'cartao-inter', 'cartao-bradesco', 'cartao-bradesco-suave', 'cartao-arte-inter', 'cartao-arte-inter-2',
        'cartao-arte-bradesco', 'cartao-arte-bradesco-2', 'cartao-chip',
    ],
    'Categoria' => [
        'categoria-azul', 'categoria-verde', 'categoria-roxo', 'categoria-rosa', 'categoria-laranja',
        'categoria-petroleo', 'categoria-cinza', 'categoria-azul-suave', 'categoria-verde-suave',
        'categoria-roxo-suave', 'categoria-rosa-suave', 'categoria-laranja-suave', 'categoria-petroleo-suave',
        'categoria-cinza-suave',
    ],
];
$tipografia = [
    ['Dinheiro livre, 84 px', 'text-[84px]/[88px] font-extrabold tracking-[-0.035em]', 'R$ 4.332,75'],
    ['Título da tela, 28 px', 'text-[28px]/[34px] font-bold tracking-[-0.01em]', 'Livre para gastar'],
    ['Valor de destaque, 24 px', 'text-[24px]/[30px] font-bold tracking-[-0.015em]', 'R$ 4.332,75'],
    ['Título de seção, 18 px', 'text-[18px]/[24px] font-semibold', 'Livre para gastar'],
    ['Texto, 16 px', 'text-[16px]/[24px]', 'Livre para gastar'],
    ['Texto forte, 16 px', 'text-[16px]/[24px] font-semibold', 'Livre para gastar'],
    ['Apoio, 14 px', 'text-[14px]/[20px] text-texto-secundario', 'Livre para gastar'],
];
$empresa = Configure::read('identidade.empresa');
$pessoal = Configure::read('identidade.pessoal');
$secao = 'mb-12';
$tituloSecao = 'mb-4 text-[18px]/[24px] font-semibold';
$painel = 'rounded-[16px] bg-painel p-6';
?>
<main class="mx-auto max-w-[1200px] px-4 py-8 md:px-10">
    <h1 class="mb-2 text-[28px]/[34px] font-bold tracking-[-0.01em]">Conferência dos componentes</h1>
    <p class="mb-10 text-[14px]/[20px] text-texto-secundario">
        Compare com as páginas Guia visual e Componentes do Figma. Os números são exemplo.
    </p>

    <section class="<?= $secao ?>" aria-labelledby="cores">
        <h2 id="cores" class="<?= $tituloSecao ?>">Cores</h2>
        <div class="<?= $painel ?> grid gap-6">
            <?php foreach ($cores as $grupo => $nomes) : ?>
                <div>
                    <h3 class="mb-2 text-[14px]/[20px] font-semibold"><?= h($grupo) ?></h3>
                    <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                        <?php foreach ($nomes as $nome) : ?>
                            <li class="text-[14px]/[20px]">
                                <span class="mb-1 block h-12 rounded-[10px] border border-borda" style="background: var(--cor-<?= h($nome) ?>)"></span>
                                <code class="text-texto-secundario">--cor-<?= h($nome) ?></code>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="tipografia">
        <h2 id="tipografia" class="<?= $tituloSecao ?>">Tipografia (Archivo)</h2>
        <div class="<?= $painel ?> grid gap-4 overflow-x-auto">
            <?php foreach ($tipografia as [$rotulo, $classes, $exemplo]) : ?>
                <div>
                    <p class="text-[14px]/[20px] text-texto-secundario"><?= h($rotulo) ?></p>
                    <p class="whitespace-nowrap <?= $classes ?>"><?= h($exemplo) ?></p>
                </div>
            <?php endforeach; ?>
            <p class="text-[14px]/[20px] text-texto-secundario">Exemplo: valores fictícios.</p>
        </div>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="botoes">
        <h2 id="botoes" class="<?= $tituloSecao ?>">Botões</h2>
        <div class="<?= $painel ?> flex flex-wrap items-center gap-4">
            <?= $this->element('botao', ['texto' => 'Salvar', 'icone' => 'check']) ?>
            <?= $this->element('botao', ['texto' => 'Cancelar', 'variacao' => 'secundario']) ?>
            <?= $this->element('botao', ['texto' => 'Excluir', 'variacao' => 'perigo', 'icone' => 'trash']) ?>
            <?= $this->element('botao', ['texto' => 'Ver tudo', 'variacao' => 'discreto']) ?>
            <?= $this->element('botao', ['texto' => 'Editar', 'variacao' => 'pequeno', 'icone' => 'pencil-simple']) ?>
            <?= $this->element('botao', ['texto' => 'Desativado', 'desativado' => true]) ?>
            <?= $this->element('botao', ['texto' => 'Salvando', 'carregando' => true]) ?>
        </div>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="campos">
        <h2 id="campos" class="<?= $tituloSecao ?>">Campos</h2>
        <div class="<?= $painel ?> grid max-w-[480px] gap-4">
            <?= $this->Form->create([
                'schema' => ['descricao' => ['type' => 'string'], 'valor' => ['type' => 'string'], 'conta' => ['type' => 'string']],
                'errors' => ['valor' => ['Informe o valor.']],
            ], ['url' => '#', 'class' => 'grid gap-4']) ?>
            <?= $this->Form->control('descricao', ['label' => 'Descrição', 'placeholder' => 'Mercado']) ?>
            <?= $this->Form->control('valor', ['label' => 'Valor', 'placeholder' => 'Exemplo: R$ 0,00']) ?>
            <?= $this->Form->control('conta', ['label' => 'Conta', 'disabled' => true, 'value' => 'Conta de exemplo']) ?>
            <?= $this->Form->end() ?>
        </div>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="menu">
        <h2 id="menu" class="<?= $tituloSecao ?>">Menu e perfis</h2>
        <div class="flex flex-wrap items-start gap-6">
            <nav class="grid gap-1 rounded-[16px] bg-menu p-4" aria-label="Exemplo de menu">
                <?= $this->element('menu_item', ['texto' => 'Início', 'icone' => 'house', 'url' => '#', 'ativo' => true]) ?>
                <?= $this->element('menu_item', ['texto' => 'Movimentações', 'icone' => 'list-bullets', 'url' => '#']) ?>
            </nav>
            <div class="<?= $painel ?> flex items-center gap-6">
                <span class="flex items-center gap-3">
                    <?= $this->element('Financeiro.bolinha_perfil', ['nome' => $pessoal['nome']]) ?>
                    <?= h($pessoal['nome']) ?>
                </span>
                <span class="flex items-center gap-3">
                    <?= $this->element('Financeiro.bolinha_perfil', ['nome' => $empresa['nome'], 'imagem' => $empresa['logo']]) ?>
                    <?= h($empresa['nome']) ?>
                </span>
            </div>
        </div>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="modais">
        <h2 id="modais" class="<?= $tituloSecao ?>">Modais</h2>
        <div class="<?= $painel ?> flex flex-wrap gap-4">
            <?= $this->element('botao', [
                'texto' => 'Abrir modal',
                'variacao' => 'secundario',
                'atributos' => ['x-data' => 'modal', 'data-modal' => 'modal-normal', 'x-on:click' => 'abrir'],
            ]) ?>
            <?= $this->element('botao', [
                'texto' => 'Abrir modal de vidro',
                'variacao' => 'secundario',
                'atributos' => ['x-data' => 'modal', 'data-modal' => 'modal-vidro', 'x-on:click' => 'abrir'],
            ]) ?>
        </div>
        <?= $this->element('modal', [
            'id' => 'modal-normal',
            'titulo' => 'Excluir movimentação?',
            'conteudo' => '<p class="mb-6">Exemplo de confirmação.</p>'
                . $this->element('botao', ['texto' => 'Excluir', 'variacao' => 'perigo']),
        ]) ?>
        <?= $this->element('modal', [
            'id' => 'modal-vidro',
            'titulo' => 'Qual perfil abrir?',
            'vidro' => true,
            'conteudo' => '<p>Exemplo da variação em vidro, só para a navegação.</p>',
        ]) ?>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="avisos">
        <h2 id="avisos" class="<?= $tituloSecao ?>">Avisos</h2>
        <p class="mb-4 text-[14px]/[20px] text-texto-secundario">
            Somem sozinhos como no sistema (erro só ao fechar). Recarregue a página para vê-los de novo.
        </p>
        <div class="grid max-w-[480px] gap-3">
            <?= $this->element('aviso', ['tipo' => 'sucesso', 'message' => 'Despesa salva.', 'params' => []]) ?>
            <?= $this->element('aviso', ['tipo' => 'sucesso', 'message' => 'Movimentação excluída.', 'params' => ['desfazer' => '/conferencia#avisos']]) ?>
            <?= $this->element('aviso', ['tipo' => 'info', 'message' => 'Exemplo de informação.', 'params' => []]) ?>
            <?= $this->element('aviso', ['tipo' => 'atencao', 'message' => 'Exemplo de atenção.', 'params' => []]) ?>
            <?= $this->element('aviso', ['tipo' => 'erro', 'message' => 'Não foi possível salvar.', 'params' => []]) ?>
        </div>
        <h3 class="mt-6 mb-3 text-[16px]/[24px] font-semibold">Aviso fixo (dentro de um cartão, não some)</h3>
        <div class="grid max-w-[480px] gap-3">
            <?= $this->element('aviso_fixo', ['tipo' => 'erro', 'titulo' => 'Esta conta não tem acesso', 'texto' => 'Entre com a conta autorizada.']) ?>
            <?= $this->element('aviso_fixo', ['tipo' => 'info', 'titulo' => 'Sua sessão terminou', 'texto' => 'Entre de novo para continuar.']) ?>
        </div>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="icones">
        <h2 id="icones" class="<?= $tituloSecao ?>">Ícones (Phosphor)</h2>
        <div class="<?= $painel ?> flex flex-wrap gap-6 text-[24px]">
            <?php foreach (['house', 'list-bullets', 'credit-card', 'bank', 'chart-pie', 'gear', 'plus', 'eye', 'eye-slash'] as $icone) : ?>
                <?= $this->element('icone', ['nome' => $icone]) ?>
            <?php endforeach; ?>
            <?= $this->element('icone', ['nome' => 'house', 'preenchido' => true]) ?>
        </div>
    </section>
</main>
